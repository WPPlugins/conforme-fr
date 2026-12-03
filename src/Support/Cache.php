<?php
/**
 * Cache helpers.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cache {
	/**
	 * Clears known caches for a product.
	 */
	public function clean_product( int $product_id ): void {
		if ( $product_id <= 0 ) {
			return;
		}

		clean_post_cache( $product_id );

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $product_id );
		}

		do_action( 'litespeed_purge_post', $product_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'wccfr_clean_product_cache', $product_id );
	}
}
