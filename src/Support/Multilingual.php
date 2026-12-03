<?php
/**
 * Multilingual compatibility helpers.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Multilingual {
	/**
	 * Resolves the original product ID when WPML or Polylang is active.
	 */
	public function get_original_product_id( int $product_id ): int {
		if ( $product_id <= 0 ) {
			return 0;
		}

		$post_type        = get_post_type( $product_id ) ?: 'product';
		$wpml_original_id = apply_filters( 'wpml_object_id', $product_id, $post_type, true, null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.

		if ( is_numeric( $wpml_original_id ) && (int) $wpml_original_id > 0 ) {
			return (int) $wpml_original_id;
		}

		if ( function_exists( 'pll_get_post' ) && function_exists( 'pll_default_language' ) ) {
			$default_language_id = pll_get_post( $product_id, pll_default_language() );

			if ( is_numeric( $default_language_id ) && (int) $default_language_id > 0 ) {
				return (int) $default_language_id;
			}
		}

		return $product_id;
	}
}
