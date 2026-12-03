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
	 * History rows of some products, oldest first. A row is written when a
	 * price changes, so a product holds a handful of them.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @param int   $limit       Most recent rows kept, at most.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_rows( array $product_ids, int $limit = 5000 ): array {
		global $wpdb;

		$product_ids = array_values( array_unique( array_filter( array_map( 'absint', $product_ids ) ) ) );

		if ( array() === $product_ids ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $product_ids ), '%d' ) );
		$query_args   = array_merge( array( self::get_table_name() ), $product_ids, array( $limit ) );

		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The table, one ID per %d, then the limit, in one array.
			$wpdb->prepare(
				// One %d per product: $placeholders holds only those markers.
				"SELECT id, product_id, price, regular_price, recorded_at FROM %i WHERE product_id IN ({$placeholders}) ORDER BY recorded_at DESC, id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$query_args
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_reverse( $rows ) : array();
	}

	/**
	 * Deletes what no reference price can need any more: rows older than
	 * $keep_days, and the daily copies that versions up to 1.0.1 wrote even
	 * when nothing changed, after 45 days. The latest row of each product
	 * always stays: it holds the price still applied.
	 *
	 * @param int $keep_days Days of history kept.
	 */
	public function purge( int $keep_days = 400 ): int {
		global $wpdb;

		$table_name = self::get_table_name();

		// The derived table is grouped, so MySQL builds it before deleting. Not
		// "history" as an alias: MariaDB reads DELETE HISTORY as its own command.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE stale FROM %i AS stale
				INNER JOIN ( SELECT product_id, MAX(id) AS latest_id FROM %i GROUP BY product_id ) AS latest ON latest.product_id = stale.product_id
				WHERE stale.id <> latest.latest_id
				AND ( stale.recorded_at < %s OR ( stale.source = %s AND stale.recorded_at < %s ) )',
				$table_name,
				$table_name,
				gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $keep_days ) ),
				'daily_snapshot',
				gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * 45 ) )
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
