<?php
/**
 * Precontractual module.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

use WCCFR\Contracts\Module_Interface;
use WCCFR\Integrations\Woo_Blocks_Precontractuel;
use WCCFR\Support\Product_Page_Positions;
use WCCFR\Support\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module implements Module_Interface {
	private WooCommerce $woocommerce;

	private Renderer $renderer;

	private Shortcodes $shortcodes;

	private Form_Download $form_download;

	public function __construct( WooCommerce $woocommerce ) {
		$this->woocommerce = $woocommerce;
		$this->renderer = new Renderer();
		$this->shortcodes = new Shortcodes( $this->renderer );
		$this->form_download = new Form_Download();
	}

	public function get_id(): string {
		return 'precontractuel';
	}

	public function get_label(): string {
		return __( 'Infos avant achat', 'conforme-fr' );
	}

	public function is_available(): bool {
		return $this->woocommerce->is_active() && $this->woocommerce->is_supported();
	}

	public function boot(): void {
		$this->shortcodes->register();
		$this->form_download->register();

		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		$this->register_product_page_outputs();
		add_action( 'woocommerce_review_order_before_submit', array( $this->renderer, 'output_checkout_notice' ), 9 );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_checkout_blocks_integration' ) );
	}

	/**
	 * Enqueues the small front stylesheet on likely screens.
	 */
	public function enqueue_assets(): void {
		$should_enqueue = false;

		if ( function_exists( 'is_product' ) && is_product() ) {
			$should_enqueue = true;
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$should_enqueue = true;
		}

		if ( ! $should_enqueue && is_singular() ) {
			$post = get_post();

			if (
				$post instanceof \WP_Post
				&& (
					has_shortcode( $post->post_content, 'wccfr_retractation' )
					|| has_shortcode( $post->post_content, 'wccfr_verification_avis' )
				)
			) {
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
			WCCFR_PATH . 'blocks/retractation',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);

		register_block_type(
			WCCFR_PATH . 'blocks/review-verification',
			array(
				'render_callback' => array( $this, 'render_review_verification_block' ),
			)
		);
	}

	/**
	 * Renders the dynamic block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_block( array $attributes = array() ): string {
		$context = isset( $attributes['context'] ) ? sanitize_key( (string) $attributes['context'] ) : 'product';

		return $this->renderer->render_notice( $context );
	}

	/**
	 * Renders the review verification dynamic block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_review_verification_block( array $attributes = array() ): string {
		return $this->renderer->render_review_verification_notice();
	}

	/**
	 * Registers the Checkout Blocks integration.
	 *
	 * @param mixed $integration_registry WooCommerce Blocks integration registry.
	 */
	public function register_checkout_blocks_integration( mixed $integration_registry ): void {
		if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) || ! method_exists( $integration_registry, 'register' ) ) {
			return;
		}

		$integration_registry->register( new Woo_Blocks_Precontractuel( $this->renderer ) );
	}

	/**
	 * Registers product page notices on configured WooCommerce hooks.
	 */
	private function register_product_page_outputs(): void {
		$retractation_position = $this->get_product_position(
			'retractation_product_position',
			Product_Page_Positions::DEFAULT_RETRACTATION
		);
		$review_position = $this->get_product_position(
			'review_verification_product_position',
			Product_Page_Positions::DEFAULT_REVIEW
		);

		add_action(
			Product_Page_Positions::get_hook( $retractation_position, Product_Page_Positions::DEFAULT_RETRACTATION ),
			array( $this->renderer, 'output_product_notice' ),
			Product_Page_Positions::get_priority( $retractation_position, Product_Page_Positions::DEFAULT_RETRACTATION )
		);

		add_action(
			Product_Page_Positions::get_hook( $review_position, Product_Page_Positions::DEFAULT_REVIEW ),
			array( $this->renderer, 'output_review_verification_notice' ),
			Product_Page_Positions::get_priority( $review_position, Product_Page_Positions::DEFAULT_REVIEW, 1 )
		);
	}

	/**
	 * Returns a configured product page position.
	 */
	private function get_product_position( string $setting_key, string $default ): string {
		$settings = get_option( 'wccfr_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		return Product_Page_Positions::sanitize( $settings[ $setting_key ] ?? $default, $default );
	}
}
