<?php
/**
 * Omnibus price history storage.
 *
 * @package WCCFR
 */

namespace WCCFR\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Price_History_Table {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; a price read must never come from a stale cache.

	/**
	 * Creates or updates the price history table.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			price decimal(19,6) NOT NULL,
			regular_price decimal(19,6) DEFAULT NULL,
			sale_price decimal(19,6) DEFAULT NULL,
			currency varchar(10) NOT NULL DEFAULT '',
			source varchar(40) NOT NULL DEFAULT '',
			recorded_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_recorded_at (product_id, recorded_at),
			KEY recorded_at (recorded_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Returns the table name.
	 */
	public static function get_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'wccfr_price_history';
	}

	/**
	 * Inserts a price snapshot.
	 *
	 * @param array<string, mixed> $snapshot Snapshot data.
	 */
	public function insert( array $snapshot ): bool {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::get_table_name(),
			array(
				'product_id'    => absint( $snapshot['product_id'] ?? 0 ),
				'price'         => $this->format_decimal( $snapshot['price'] ?? null ),
				'regular_price' => $this->format_nullable_decimal( $snapshot['regular_price'] ?? null ),
				'sale_price'    => $this->format_nullable_decimal( $snapshot['sale_price'] ?? null ),
				'currency'      => sanitize_text_field( (string) ( $snapshot['currency'] ?? '' ) ),
				'source'        => sanitize_key( (string) ( $snapshot['source'] ?? '' ) ),
				'recorded_at'   => sanitize_text_field( (string) ( $snapshot['recorded_at'] ?? current_time( 'mysql', true ) ) ),
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $inserted;
	}

	/**
	 * Returns the latest snapshot for a product.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_latest_for_product( int $product_id ): ?array {
		global $wpdb;

		$table_name = self::get_table_name();
		$row        = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d ORDER BY recorded_at DESC, id DESC LIMIT 1',
				$table_name,
				$product_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Returns the lowest observed price for a list of products.
	 *
	 * @param int[] $product_ids Product IDs.
	 */
	public function get_lowest_price( array $product_ids, int $days = 30 ): ?float {
		global $wpdb;

		$product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );

		if ( array() === $product_ids ) {
			return null;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $product_ids ), '%d' ) );
		$since        = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $days ) );
		$table_name   = self::get_table_name();
		$query_args   = array_merge( array( $table_name ), $product_ids, array( $since ) );

		$value = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The table, one ID per %d, then the other values, in one array.
			$wpdb->prepare(
				// One %d per product: $placeholders holds only those markers.
				"SELECT MIN(price) FROM %i WHERE product_id IN ({$placeholders}) AND recorded_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$query_args
			)
		);

		if ( null === $value ) {
			return null;
		}

		return (float) $value;
	}

	/**
	 * Returns the lowest observed price excluding the current active price.
	 *
	 * @param int[] $product_ids   Product IDs.
	 * @param mixed $current_price Current active product price.
	 */
	public function get_lowest_price_excluding_current( array $product_ids, mixed $current_price, int $days = 30 ): ?float {
		global $wpdb;

		$product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );

		if ( array() === $product_ids ) {
			return null;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $product_ids ), '%d' ) );
		$since        = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $days ) );
		$table_name   = self::get_table_name();
		$query_args   = array_merge(
			array( $table_name ),
			$product_ids,
			array(
				$since,
				$this->format_decimal( $current_price ),
			)
		);

		$value = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The table, one ID per %d, then the other values, in one array.
			$wpdb->prepare(
				// One %d per product: $placeholders holds only those markers.
				"SELECT MIN(price) FROM %i WHERE product_id IN ({$placeholders}) AND recorded_at >= %s AND ABS(price - %f) > 0.000001", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$query_args
			)
		);

		if ( null === $value ) {
			return null;
		}

		return (float) $value;
	}

	/**
	 * Deletes old snapshots.
	 */
	public function purge_older_than( int $days = 45 ): int {
		global $wpdb;

		$table_name = self::get_table_name();
		$before     = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $days ) );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE recorded_at < %s',
				$table_name,
				$before
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Returns the number of stored snapshots.
	 */
	public function count(): int {
		global $wpdb;

		$table_name = self::get_table_name();

		if ( $table_name !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) ) {
			return 0;
		}

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name ) );
	}

	/**
	 * Formats a decimal value for storage.
	 */
	private function format_decimal( mixed $value ): string {
		if ( function_exists( 'wc_format_decimal' ) ) {
			return wc_format_decimal( $value, 6 );
		}

		return number_format( (float) $value, 6, '.', '' );
	}

	/**
	 * Formats a nullable decimal value for storage.
	 */
	private function format_nullable_decimal( mixed $value ): ?string {
		if ( null === $value || '' === $value ) {
			return null;
		}

		return $this->format_decimal( $value );
	}
	// phpcs:enable
}
