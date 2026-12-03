<?php
/**
 * WooCommerce Checkout Blocks integration for precontractual notices.
 *
 * @package WCCFR
 */

namespace WCCFR\Integrations;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use WCCFR\Modules\Precontractuel\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Woo_Blocks_Precontractuel implements IntegrationInterface {
	private Renderer $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Returns the integration name used by wcSettings.
	 */
	public function get_name(): string {
		return 'wccfr-precontractuel';
	}

	/**
	 * Registers scripts for Checkout Blocks.
	 */
	public function initialize(): void {
		$script_path = 'assets/front/js/precontractuel-blocks-checkout.js';

		wp_register_script(
			'wccfr-precontractuel-blocks-checkout',
			WCCFR_URL . $script_path,
			array( 'wp-element', 'wp-i18n', 'wp-plugins', 'wc-blocks-checkout', 'wc-settings' ),
			$this->get_asset_version( WCCFR_PATH . $script_path ),
			true
		);

		wp_set_script_translations( 'wccfr-precontractuel-blocks-checkout', 'conforme-fr', WCCFR_PATH . 'languages' );
	}

	/**
	 * Returns frontend script handles.
	 *
	 * @return string[]
	 */
	public function get_script_handles(): array {
		return array( 'wccfr-precontractuel-blocks-checkout' );
	}

	/**
	 * Returns editor script handles.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles(): array {
		return array( 'wccfr-precontractuel-blocks-checkout' );
	}

	/**
	 * Returns server data exposed to the Checkout Blocks script.
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data(): array {
		return $this->renderer->get_checkout_blocks_data();
	}

	private function get_asset_version( string $file_path ): string {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && file_exists( $file_path ) ) {
			return (string) filemtime( $file_path );
		}

		return WCCFR_VERSION;
	}
}
