<?php
/**
 * WooCommerce product page positions.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Product_Page_Positions {
	public const DEFAULT_OMNIBUS     = 'summary_after_price';
	public const DEFAULT_RETRACTATION = 'summary_after_add_to_cart';
	public const DEFAULT_REVIEW      = 'summary_after_add_to_cart';
	public const DEFAULT_AGEC        = 'after_summary_before_tabs';

	/**
	 * Returns admin choices.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		return array(
			'summary_before_title'     => __( 'Avant le titre', 'conforme-fr' ),
			'summary_after_title'      => __( 'Après le titre', 'conforme-fr' ),
			'summary_after_price'      => __( 'Après le prix', 'conforme-fr' ),
			'summary_after_excerpt'    => __( 'Après la description courte', 'conforme-fr' ),
			'summary_after_add_to_cart' => __( 'Après le bouton d\'achat', 'conforme-fr' ),
			'summary_after_meta'       => __( 'Après les métas produit', 'conforme-fr' ),
			'after_summary_before_tabs' => __( 'Avant les onglets produit', 'conforme-fr' ),
			'after_summary_after_tabs'  => __( 'Après les onglets produit', 'conforme-fr' ),
		);
	}

	/**
	 * Sanitizes a stored product page position.
	 */
	public static function sanitize( mixed $position, string $default ): string {
		$position = sanitize_key( (string) $position );
		$default  = sanitize_key( $default );

		if ( ! isset( self::definitions()[ $default ] ) ) {
			$default = self::DEFAULT_OMNIBUS;
		}

		return isset( self::definitions()[ $position ] ) ? $position : $default;
	}

	/**
	 * Returns the WooCommerce hook for a position.
	 */
	public static function get_hook( string $position, string $default ): string {
		$position    = self::sanitize( $position, $default );
		$definitions = self::definitions();

		return $definitions[ $position ]['hook'];
	}

	/**
	 * Returns the WooCommerce priority for a position.
	 */
	public static function get_priority( string $position, string $default, int $offset = 0 ): int {
		$position    = self::sanitize( $position, $default );
		$definitions = self::definitions();

		return $definitions[ $position ]['priority'] + $offset;
	}

	/**
	 * Returns hook/priority definitions.
	 *
	 * @return array<string, array{hook: string, priority: int}>
	 */
	private static function definitions(): array {
		return array(
			'summary_before_title'      => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 4,
			),
			'summary_after_title'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 6,
			),
			'summary_after_price'       => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 11,
			),
			'summary_after_excerpt'     => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 21,
			),
			'summary_after_add_to_cart' => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 31,
			),
			'summary_after_meta'        => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 41,
			),
			'after_summary_before_tabs' => array(
				'hook'     => 'woocommerce_after_single_product_summary',
				'priority' => 5,
			),
			'after_summary_after_tabs'  => array(
				'hook'     => 'woocommerce_after_single_product_summary',
				'priority' => 11,
			),
		);
	}
}
