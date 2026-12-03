<?php
/**
 * Omnibus module.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Omnibus;

use WCCFR\Contracts\Module_Interface;
use WCCFR\Database\Price_History_Table;
use WCCFR\Support\Action_Scheduler;
use WCCFR\Support\Cache;
use WCCFR\Support\Multilingual;
use WCCFR\Support\Product_Page_Positions;
use WCCFR\Support\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module implements Module_Interface {
	private const DAILY_SNAPSHOT_HOOK = 'wccfr_omnibus_daily_snapshot';

	private WooCommerce $woocommerce;

	private Action_Scheduler $action_scheduler;

	private Price_History $price_history;

	private Renderer $renderer;

	private Shortcodes $shortcodes;

	/**
	 * Products whose mention is already on the page.
	 *
	 * @var array<int, true>
	 */
	private array $shown = array();

	public function __construct( WooCommerce $woocommerce, Action_Scheduler $action_scheduler, Cache $cache, Multilingual $multilingual ) {
		$this->woocommerce      = $woocommerce;
		$this->action_scheduler = $action_scheduler;
		$this->price_history    = new Price_History( new Price_History_Table(), $cache, $multilingual );
		$this->renderer         = new Renderer( $this->price_history );
		$this->shortcodes       = new Shortcodes( $this->renderer );
	}

	public function get_id(): string {
		return 'omnibus';
	}

	public function get_label(): string {
		return __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' );
	}

	public function is_available(): bool {
		return $this->woocommerce->is_active() && $this->woocommerce->is_supported();
	}

	public function boot(): void {
		add_action( 'woocommerce_before_product_object_save', array( $this->price_history, 'capture_before_product_save' ), 10, 1 );
		add_action( 'woocommerce_new_product', array( $this->price_history, 'capture_product_after_save' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( $this->price_history, 'capture_product_after_save' ), 10, 1 );
		add_action( 'woocommerce_new_product_variation', array( $this->price_history, 'capture_product_after_save' ), 10, 1 );
		add_action( 'woocommerce_update_product_variation', array( $this->price_history, 'capture_product_after_save' ), 10, 1 );
		add_action( 'woocommerce_scheduled_sales', array( $this->price_history, 'capture_all_products' ), 20 );
		add_action( self::DAILY_SNAPSHOT_HOOK, array( $this->price_history, 'capture_all_products' ) );
		add_action( 'wccfr_deactivate', array( $this, 'unschedule' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		$this->register_product_page_output();
		$this->shortcodes->register();
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'render_block', array( $this, 'inject_into_price_block' ), 10, 3 );

		$this->schedule_snapshots();
		$this->enqueue_initial_snapshot();
	}

	/**
	 * Enqueues the small front stylesheet on likely Omnibus screens.
	 */
	public function enqueue_assets(): void {
		$should_enqueue = false;

		if ( function_exists( 'is_product' ) && is_product() ) {
			$should_enqueue = true;
		}

		if ( ! $should_enqueue && is_singular() ) {
			$post = get_post();

			if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'wccfr_prix_reference' ) ) {
				$should_enqueue = true;
			}
		}

		if ( $should_enqueue ) {
			wp_enqueue_style( 'wccfr-front' );
		}
	}

	/**
	 * Registers the dynamic Gutenberg block.
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			WCCFR_PATH . 'blocks/omnibus-reference-price',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Renders the dynamic block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_block( array $attributes = array() ): string {
		$product_id = isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;

		if ( $product_id > 0 ) {
			return $this->renderer->render_for_product_id( $product_id );
		}

		return $this->renderer->render_for_current_product();
	}

	/**
	 * Appends the reference price right after WooCommerce's own Product
	 * Price block, so the mention still appears when a merchant's product
	 * page uses the block-based Single Product template instead of the
	 * classic template - the hooks used by register_product_page_output()
	 * only fire in the classic rendering path and never run there.
	 *
	 * @param string                $block_content Rendered block HTML.
	 * @param array<string, mixed>  $block         Parsed block, with 'blockName'.
	 * @param \WP_Block|null        $instance      Block instance (has ->context).
	 */
	public function inject_into_price_block( string $block_content, array $block, $instance = null ): string {
		if ( 'woocommerce/product-price' !== ( $block['blockName'] ?? '' ) || ! self::is_display_enabled() ) {
			return $block_content;
		}

		if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return $block_content;
		}

		$current_product_id = get_queried_object_id();
		$context_product_id = isset( $instance->context['postId'] ) ? absint( $instance->context['postId'] ) : 0;

		if ( $context_product_id > 0 && $context_product_id !== $current_product_id ) {
			// A Product Price block rendered for a different product, e.g.
			// inside a "Related products" grid on the same page.
			return $block_content;
		}

		if ( isset( $this->shown[ $current_product_id ] ) ) {
			return $block_content;
		}

		$this->shown[ $current_product_id ] = true;
		$product                            = wc_get_product( $current_product_id );

		return $block_content . $this->renderer->render_for_product( $product );
	}

	/**
	 * Classic hook output. Recent WooCommerce versions also fire the classic
	 * hooks inside block templates, next to the Product Price block that
	 * inject_into_price_block() completes: the first one to run wins.
	 */
	public function output_once(): void {
		global $product;

		$product_id = is_object( $product ) && method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;

		if ( $product_id < 1 || isset( $this->shown[ $product_id ] ) ) {
			return;
		}

		$this->shown[ $product_id ] = true;
		$this->renderer->output_for_current_product();
	}

	/**
	 * Unschedules Omnibus background work.
	 */
	public function unschedule(): void {
		$this->action_scheduler->unschedule_all( self::DAILY_SNAPSHOT_HOOK );
	}

	/**
	 * Schedules daily snapshots.
	 */
	private function schedule_snapshots(): void {
		$this->action_scheduler->schedule_recurring( self::DAILY_SNAPSHOT_HOOK, DAY_IN_SECONDS );
	}

	/**
	 * Queues the first snapshot once so fresh installs have a baseline.
	 */
	private function enqueue_initial_snapshot(): void {
		if ( get_option( 'wccfr_omnibus_initial_snapshot_enqueued', false ) ) {
			return;
		}

		$this->action_scheduler->enqueue_async( self::DAILY_SNAPSHOT_HOOK );
		update_option( 'wccfr_omnibus_initial_snapshot_enqueued', time(), false );
	}

	/**
	 * Registers product page output on the configured WooCommerce hook.
	 */
	private function register_product_page_output(): void {
		if ( ! self::is_display_enabled() ) {
			return;
		}

		$position = $this->get_product_position();

		add_action(
			Product_Page_Positions::get_hook( $position, Product_Page_Positions::DEFAULT_OMNIBUS ),
			array( $this, 'output_once' ),
			Product_Page_Positions::get_priority( $position, Product_Page_Positions::DEFAULT_OMNIBUS )
		);
	}

	/**
	 * Whether the mention is added to product pages automatically. Shortcode
	 * and block work either way.
	 */
	public static function is_display_enabled(): bool {
		$settings = get_option( 'wccfr_settings', array() );

		return ! is_array( $settings ) || ! array_key_exists( 'display_omnibus_product', $settings ) || ! empty( $settings['display_omnibus_product'] );
	}

	/**
	 * Returns the configured product page position.
	 */
	private function get_product_position(): string {
		$settings = get_option( 'wccfr_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		return Product_Page_Positions::sanitize(
			$settings['omnibus_product_position'] ?? Product_Page_Positions::DEFAULT_OMNIBUS,
			Product_Page_Positions::DEFAULT_OMNIBUS
		);
	}
}
