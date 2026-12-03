<?php
/**
 * WooCommerce compatibility helpers.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WooCommerce {
	/**
	 * Returns whether WooCommerce is active.
	 */
	public function is_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Returns whether the current WooCommerce version is supported.
	 */
	public function is_supported(): bool {
		$version = $this->get_version();

		if ( '' === $version ) {
			return false;
		}

		return version_compare( $version, WCCFR_MIN_WC, '>=' );
	}

	/**
	 * Returns the WooCommerce version.
	 */
	public function get_version(): string {
		if ( ! $this->is_active() ) {
			return '';
		}

		$woocommerce = WC();

		return isset( $woocommerce->version ) ? (string) $woocommerce->version : '';
	}

	/**
	 * Returns a readable WooCommerce status.
	 */
	public function get_status_label(): string {
		if ( ! $this->is_active() ) {
			return __( 'Absent', 'conforme-fr' );
		}

		if ( ! $this->is_supported() ) {
			return sprintf(
				/* translators: 1: current WooCommerce version, 2: minimum supported version. */
				__( 'Version %1$s détectée, %2$s minimum conseillée', 'conforme-fr' ),
				$this->get_version(),
				WCCFR_MIN_WC
			);
		}

		return sprintf(
			/* translators: %s: WooCommerce version. */
			__( 'Actif, version %s', 'conforme-fr' ),
			$this->get_version()
		);
	}
}
