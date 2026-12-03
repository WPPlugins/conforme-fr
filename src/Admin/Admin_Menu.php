<?php
/**
 * Admin menu.
 *
 * @package WCCFR
 */

namespace WCCFR\Admin;

use WCCFR\Modules\Precontractuel\Paid_Options_Admin;
use WCCFR\Support\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin_Menu {
	private Capabilities $capabilities;

	private Dashboard_Page $dashboard_page;

	private Settings_Page $settings_page;

	private Help_Page $help_page;

	private Paid_Options_Admin $precontractual_page;

	public function __construct( Capabilities $capabilities, Dashboard_Page $dashboard_page, Settings_Page $settings_page, Help_Page $help_page, Paid_Options_Admin $precontractual_page ) {
		$this->capabilities        = $capabilities;
		$this->dashboard_page      = $dashboard_page;
		$this->settings_page       = $settings_page;
		$this->help_page           = $help_page;
		$this->precontractual_page = $precontractual_page;
	}

	/**
	 * Registers admin hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 10 );
		add_action( 'admin_menu', array( $this, 'add_tail_menu' ), 99 );
		add_action( 'admin_init', array( $this->settings_page, 'register_settings' ) );
	}

	/**
	 * Adds plugin menu pages.
	 */
	public function add_menu(): void {
		$capability = $this->capabilities->manage_plugin();

		add_menu_page(
			__( 'Conformité FR', 'conforme-fr' ),
			__( 'Conformité FR', 'conforme-fr' ),
			$capability,
			'wccfr',
			array( $this->dashboard_page, 'render' ),
			'dashicons-shield-alt',
			56
		);

		add_submenu_page(
			'wccfr',
			__( 'Tableau de bord', 'conforme-fr' ),
			__( 'Tableau de bord', 'conforme-fr' ),
			$capability,
			'wccfr',
			array( $this->dashboard_page, 'render' )
		);

		add_submenu_page(
			'wccfr',
			__( 'Infos avant achat', 'conforme-fr' ),
			__( 'Infos avant achat', 'conforme-fr' ),
			$capability,
			'wccfr-precontractuel',
			array( $this->precontractual_page, 'render' )
		);
	}

	/**
	 * Adds tail menu pages after module screens.
	 */
	public function add_tail_menu(): void {
		$capability = $this->capabilities->manage_plugin();

		add_submenu_page(
			'wccfr',
			__( 'Réglages', 'conforme-fr' ),
			__( 'Réglages', 'conforme-fr' ),
			$capability,
			'wccfr-settings',
			array( $this->settings_page, 'render' )
		);

		add_submenu_page(
			'wccfr',
			__( 'Aide', 'conforme-fr' ),
			__( 'Aide', 'conforme-fr' ),
			$capability,
			'wccfr-help',
			array( $this->help_page, 'render' )
		);
	}
}
