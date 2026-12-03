<?php
/**
 * Plugin Name: Conforme FR – French Compliance for WooCommerce
 * Plugin URI: https://conforme-wp.fr/
 * Description: Aide les boutiques WooCommerce françaises à afficher le prix de référence Omnibus et les informations avant achat (droit de rétractation).
 * Version: 1.0.4
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Facilitech
 * Author URI: https://facilitech.fr/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: conforme-fr
 * Domain Path: /languages
 *
 * @package WCCFR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WCCFR_VERSION', '1.0.4' );
define( 'WCCFR_FILE', __FILE__ );
define( 'WCCFR_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCCFR_URL', plugin_dir_url( __FILE__ ) );
define( 'WCCFR_BASENAME', plugin_basename( __FILE__ ) );
define( 'WCCFR_API_BASE_URL', 'https://api.facilitech.fr/v1' );
define( 'WCCFR_CUSTOMER_ACCOUNT_URL', 'https://conforme-wp.fr/mon-compte' );
define( 'WCCFR_PRICING_URL', 'https://conforme-wp.fr/tarifs' );
define( 'WCCFR_SUPPORT_URL', 'https://conforme-wp.fr/support' );
define( 'WCCFR_FAQ_URL', 'https://conforme-wp.fr/faq' );
define( 'WCCFR_MIN_PHP', '8.1' );
define( 'WCCFR_MIN_WP', '6.5' );
define( 'WCCFR_MIN_WC', '8.3' );

if ( version_compare( PHP_VERSION, WCCFR_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: plugin name, 2: minimum PHP version, 3: current PHP version. */
						__( '%1$s nécessite PHP %2$s minimum. Version actuelle : %3$s.', 'conforme-fr' ),
						'Conforme FR',
						WCCFR_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}
	);

	return;
}

$wccfr_autoload = WCCFR_PATH . 'vendor/autoload.php';

if ( file_exists( $wccfr_autoload ) ) {
	require_once $wccfr_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'WCCFR\\';

			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}

			$relative_class = substr( $class_name, strlen( $prefix ) );
			$relative_path  = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class );
			$file_path      = WCCFR_PATH . 'src' . DIRECTORY_SEPARATOR . $relative_path . '.php';

			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			}
		}
	);
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCCFR_FILE, true );
			// The withdrawal notice has its own Checkout block integration.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WCCFR_FILE, true );
		}
	}
);

register_activation_hook( WCCFR_FILE, array( 'WCCFR\Database\Installer', 'activate' ) );
register_deactivation_hook( WCCFR_FILE, array( 'WCCFR\Database\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		WCCFR\Plugin::instance()->boot();
	}
);
