<?php
/**
 * Asset loading.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Assets {
	/**
	 * Screens using the ui.css design.
	 */
	private const UI_PAGES = array( 'wccfr', 'wccfr-settings', 'wccfr-help', 'wccfr-precontractuel', 'wccfr-legal-pages', 'wccfr-agec', 'wccfr-accessibilite', 'wccfr-facturio' );

	/**
	 * Registers asset hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_front' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Enqueues admin assets on plugin screens only.
	 */
	public function enqueue_admin( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'wccfr' ) ) {
			return;
		}

		wp_enqueue_style(
			'wccfr-admin',
			WCCFR_URL . 'assets/admin/css/admin.css',
			array(),
			WCCFR_VERSION
		);

		wp_enqueue_script(
			'wccfr-admin',
			WCCFR_URL . 'assets/admin/js/admin.js',
			array(),
			WCCFR_VERSION,
			true
		);

		$page = (string) substr( $hook_suffix, (int) strpos( $hook_suffix, '_page_' ) + strlen( '_page_' ) );

		if ( ! in_array( $page, self::UI_PAGES, true ) ) {
			return;
		}

		wp_enqueue_style(
			'wccfr-ui',
			WCCFR_URL . 'assets/admin/css/ui.css',
			array( 'wccfr-admin' ),
			WCCFR_VERSION
		);

		wp_enqueue_script(
			'wccfr-ui',
			WCCFR_URL . 'assets/admin/js/ui.js',
			array(),
			WCCFR_VERSION,
			true
		);

		if ( 'wccfr-settings' === $page ) {
			wp_enqueue_script(
				'wccfr-settings',
				WCCFR_URL . 'assets/admin/js/settings.js',
				array(),
				WCCFR_VERSION,
				true
			);
		}
	}

	/**
	 * Registers front assets for future modules.
	 */
	public function register_front(): void {
		wp_register_style(
			'wccfr-front',
			WCCFR_URL . 'assets/front/css/front.css',
			array(),
			WCCFR_VERSION
		);
	}
}
