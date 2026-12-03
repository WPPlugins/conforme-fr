<?php
/**
 * Omnibus price history service.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Omnibus;

use WCCFR\Database\Price_History_Table;
use WCCFR\Support\Cache;
use WCCFR\Support\Multilingual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Price_History {
	/**
	 * Products on sale whose reference price is unknown, for the dashboard.
	 */
	public const MISSING_OPTION = 'wccfr_omnibus_missing_reference';

	private Price_History_Table $table;

	private Cache $cache;

	private Multilingual $multilingual;

	/**
	 * Reference prices already computed during this request.
	 *
	 * @var array<int, float|null>
	 */
	private array $references = array();

	public function __construct( Price_History_Table $table, Cache $cache, Multilingual $multilingual ) {
		$this->table        = $table;
		$this->cache        = $cache;
		$this->multilingual = $multilingual;
	}

	/**
	 * Captures the previous product price before WooCommerce saves changes.
	 *
	 * @param mixed $product WooCommerce product object.
	 */
	public function capture_before_product_save( mixed $product ): void {
		if ( ! $this->is_product( $product ) || ! $this->has_price_changes( $product ) ) {
			return;
		}

		$product_id = (int) $product->get_id();

		if ( $product_id <= 0 ) {
			return;
		}

		$stored_product = wc_get_product( $product_id );

		if ( ! $this->is_product( $stored_product ) ) {
			return;
		}

		$this->capture_product( $stored_product, 'before_price_change', false );
	}

	/**
	 * Captures a product after WooCommerce saves it.
	 */
	public function capture_product_after_save( int $product_id ): void {
		$this->capture_product_id( $product_id, 'product_save', false );
	}

	/**
	 * Daily check: records the prices that changed without a product save
	 * (imports, direct edits), then lists the promotions with no reference.
	 */
	public function capture_all_products(): void {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return;
		}

		$page     = 1;
		$per_page = 100;

		do {
			$product_ids = wc_get_products(
				array(
					'limit'  => $per_page,
					'page'   => $page,
					'return' => 'ids',
					'status' => array( 'publish', 'private' ),
					'type'   => array( 'simple', 'variable', 'variation', 'external' ),
				)
			);

			foreach ( $product_ids as $product_id ) {
				$this->capture_product_id( (int) $product_id, 'daily_check', false );
			}

			++$page;
		} while ( count( $product_ids ) === $per_page );

		$this->table->purge();
		update_option( 'wccfr_omnibus_last_snapshot_at', time(), false );
		$this->refresh_missing_references();
	}

	/**
	 * Products on sale whose reference price cannot be found: the promotion
	 * started before the plugin recorded their price. The notice cannot show
	 * on them; the dashboard lists them.
	 */
	public function refresh_missing_references(): void {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			return;
		}

		$missing = array();
		$ids     = array_unique( array_filter( array_map( 'absint', wc_get_product_ids_on_sale() ) ) );

		foreach ( array_slice( $ids, 0, 1000 ) as $product_id ) {
			$product = wc_get_product( $product_id );

			// A variation counts through its parent product.
			if ( ! $this->is_product( $product ) || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || ! $product->is_on_sale() ) {
				continue;
			}

			if ( null === $this->get_reference_price( $product ) ) {
				$missing[] = (int) $product->get_id();
			}
		}

		update_option(
			self::MISSING_OPTION,
			array(
				'count' => count( $missing ),
				'ids'   => array_slice( $missing, 0, 20 ),
				'at'    => time(),
			),
			false
		);
	}

	/**
	 * Captures one product by ID.
	 */
	public function capture_product_id( int $product_id, string $source, bool $force ): void {
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $product_id );

		if ( ! $this->is_product( $product ) ) {
			return;
		}

		$this->capture_product( $product, $source, $force );
	}

	/**
	 * Returns the reference price for a product.
	 *
	 * @param mixed $product WooCommerce product object.
	 */
	public function get_reference_price( mixed $product ): ?float {
		if ( ! $this->is_product( $product ) ) {
			return null;
		}

		if ( '' === $product->get_price( 'edit' ) ) {
			return null;
		}

		$product_id = (int) $product->get_id();

		if ( ! array_key_exists( $product_id, $this->references ) ) {
			$this->references[ $product_id ] = Reference_Price::calculate(
				$this->table->get_rows( $this->get_history_product_ids( $product ) ),
				time(),
				$this->get_sale_start( $product )
			);
		}

		return $this->references[ $product_id ];
	}

	/**
	 * Start of a scheduled sale, while WooCommerce still holds it (it clears
	 * the date once the sale has started).
	 *
	 * @param mixed $product WooCommerce product object.
	 */
	private function get_sale_start( mixed $product ): ?int {
		if ( ! method_exists( $product, 'get_date_on_sale_from' ) ) {
			return null;
		}

		$date = $product->get_date_on_sale_from( 'edit' );

		return is_object( $date ) && method_exists( $date, 'getTimestamp' ) ? (int) $date->getTimestamp() : null;
	}

	/**
	 * Returns product IDs that should count for history lookup.
	 *
	 * @param mixed $product WooCommerce product object.
	 *
	 * @return int[]
	 */
	public function get_history_product_ids( mixed $product ): array {
		if ( ! $this->is_product( $product ) ) {
			return array();
		}

		$product_ids = array( $this->multilingual->get_original_product_id( (int) $product->get_id() ) );

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$product_ids[] = $this->multilingual->get_original_product_id( (int) $child_id );
			}
		}

		return array_values( array_unique( array_filter( $product_ids ) ) );
	}

	/**
	 * Captures a WooCommerce product object.
	 *
	 * @param mixed  $product WooCommerce product object.
	 * @param string $source  Snapshot source.
	 * @param bool   $force   Whether to insert even if the latest price is identical.
	 */
	private function capture_product( mixed $product, string $source, bool $force ): void {
		$snapshot = $this->get_snapshot( $product, $source );

		if ( null === $snapshot ) {
			return;
		}

		if ( ! $force && ! $this->snapshot_differs_from_latest( $snapshot ) ) {
			return;
		}

		if ( $this->table->insert( $snapshot ) ) {
			unset( $this->references[ (int) $product->get_id() ] );
			$this->cache->clean_product( (int) $product->get_id() );
		}
	}

	/**
	 * Returns a snapshot payload for a product.
	 *
	 * @param mixed  $product WooCommerce product object.
	 * @param string $source  Snapshot source.
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_snapshot( mixed $product, string $source ): ?array {
		$price = $product->get_price( 'edit' );

		if ( '' === $price ) {
			return null;
		}

		return array(
			'product_id'    => $this->multilingual->get_original_product_id( (int) $product->get_id() ),
			'price'         => $price,
			'regular_price' => $product->get_regular_price( 'edit' ),
			'sale_price'    => $product->get_sale_price( 'edit' ),
			'currency'      => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'source'        => $source,
			'recorded_at'   => current_time( 'mysql', true ),
		);
	}

	/**
	 * Checks whether a snapshot differs from the latest one.
	 *
	 * @param array<string, mixed> $snapshot Snapshot payload.
	 */
	private function snapshot_differs_from_latest( array $snapshot ): bool {
		$latest = $this->table->get_latest_for_product( absint( $snapshot['product_id'] ?? 0 ) );

		if ( null === $latest ) {
			return true;
		}

		return $this->decimal_differs( $latest['price'] ?? null, $snapshot['price'] ?? null )
			|| $this->decimal_differs( $latest['regular_price'] ?? null, $snapshot['regular_price'] ?? null )
			|| $this->decimal_differs( $latest['sale_price'] ?? null, $snapshot['sale_price'] ?? null )
			|| (string) ( $latest['currency'] ?? '' ) !== (string) ( $snapshot['currency'] ?? '' );
	}

	/**
	 * Checks whether two decimal values differ.
	 */
	private function decimal_differs( mixed $left, mixed $right ): bool {
		if ( ( null === $left || '' === $left ) && ( null === $right || '' === $right ) ) {
			return false;
		}

		return abs( (float) $left - (float) $right ) > 0.000001;
	}

	/**
	 * Checks whether the object looks like a WooCommerce product.
	 */
	private function is_product( mixed $product ): bool {
		return is_object( $product )
			&& method_exists( $product, 'get_id' )
			&& method_exists( $product, 'get_price' )
			&& method_exists( $product, 'is_type' );
	}

	/**
	 * Checks whether WooCommerce says price fields changed.
	 *
	 * @param mixed $product WooCommerce product object.
	 */
	private function has_price_changes( mixed $product ): bool {
		if ( ! method_exists( $product, 'get_changes' ) ) {
			return true;
		}

		$changes = $product->get_changes();

		if ( ! is_array( $changes ) ) {
			return true;
		}

		return array_intersect( array( 'price', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to' ), array_keys( $changes ) ) !== array();
	}
}
