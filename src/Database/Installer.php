<?php
/**
 * Install and lifecycle routines.
 *
 * @package WCCFR
 */

namespace WCCFR\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {
	/**
	 * Default wording of the review verification notice.
	 */
	private const REVIEW_TEXT = 'Les avis clients affichés sur ce site proviennent de clients ayant passé commande. Ils peuvent faire l\'objet d\'une modération avant publication.';

	/**
	 * Same wording, as versions before 1.0.0 saved it, without accents.
	 */
	private const OLD_REVIEW_TEXT = 'Les avis clients affiches sur ce site proviennent de clients ayant passe commande. Ils peuvent faire l\'objet d\'une moderation avant publication.';

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		self::install();

		if ( false === get_option( 'wccfr_settings', false ) ) {
			add_option(
				'wccfr_settings',
				array(
					'api_base_url'                        => WCCFR_API_BASE_URL,
					'license_key'                         => '',
					'delete_data_on_uninstall'            => 0,
					'display_omnibus_product'             => 1,
					'omnibus_product_position'            => 'summary_after_price',
					'display_retractation_product'        => 1,
					'retractation_product_position'       => 'summary_after_add_to_cart',
					'display_retractation_checkout'       => 1,
					'display_review_verification_product' => 1,
					'review_verification_product_position' => 'summary_after_add_to_cart',
					'review_verification_method'          => self::REVIEW_TEXT,
					'display_agec_product'                => 1,
					'agec_product_position'               => 'after_summary_before_tabs',
				)
			);
		}

		if ( false === get_option( 'wccfr_enabled_modules', false ) ) {
			add_option( 'wccfr_enabled_modules', array( 'omnibus', 'precontractuel' ) );
		}
	}

	/**
	 * Runs migrations when a copied plugin version changes.
	 */
	public static function maybe_upgrade(): void {
		$installed_version = get_option( 'wccfr_version', '' );

		if ( WCCFR_VERSION === $installed_version ) {
			return;
		}

		self::install();
	}

	/**
	 * Installs or updates plugin storage.
	 */
	private static function install(): void {
		Price_History_Table::install();
		self::fix_review_text();

		update_option( 'wccfr_version', WCCFR_VERSION );
	}

	/**
	 * Puts the accents back in the default review notice, unless the
	 * merchant wrote their own.
	 */
	private static function fix_review_text(): void {
		$settings = get_option( 'wccfr_settings', array() );

		if ( is_array( $settings ) && self::OLD_REVIEW_TEXT === ( $settings['review_verification_method'] ?? null ) ) {
			$settings['review_verification_method'] = self::REVIEW_TEXT;
			update_option( 'wccfr_settings', $settings );
		}
	}

	/**
	 * Runs on plugin deactivation.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'wccfr_omnibus_daily_snapshot', array(), 'wccfr' );
			as_unschedule_all_actions( 'wccfr_daily_license_check', array(), 'wccfr' );
		}

		do_action( 'wccfr_deactivate' );
	}
}
