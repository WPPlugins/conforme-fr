<?php
/**
 * Plugin kernel.
 *
 * @package WCCFR
 */

namespace WCCFR;

use WCCFR\Admin\Admin_Menu;
use WCCFR\Admin\Dashboard_Page;
use WCCFR\Admin\Help_Page;
use WCCFR\Admin\Settings_Page;
use WCCFR\Api\Api_Client;
use WCCFR\Compliance\Locked_Preview;
use WCCFR\Compliance\Score_Calculator;
use WCCFR\Database\Installer;
use WCCFR\Database\Price_History_Table;
use WCCFR\Licensing\License_Client;
use WCCFR\Licensing\License_Manager;
use WCCFR\Module_Loader;
use WCCFR\Modules\Omnibus\Module as Omnibus_Module;
use WCCFR\Modules\Precontractuel\Module as Precontractuel_Module;
use WCCFR\Modules\Precontractuel\Paid_Options_Admin;
use WCCFR\Modules\Precontractuel\Paid_Options_Scanner;
use WCCFR\Support\Action_Scheduler;
use WCCFR\Support\Assets;
use WCCFR\Support\Cache;
use WCCFR\Support\Capabilities;
use WCCFR\Support\Multilingual;
use WCCFR\Support\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap and singleton.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Module loader.
	 *
	 * @var Module_Loader
	 */
	private Module_Loader $module_loader;

	/**
	 * Licensing service.
	 *
	 * @var License_Manager
	 */
	private License_Manager $license_manager;

	/**
	 * Returns the singleton instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boots plugin services.
	 */
	public function boot(): void {
		Installer::maybe_upgrade();

		$capabilities     = new Capabilities();
		$woocommerce      = new WooCommerce();
		$action_scheduler = new Action_Scheduler();
		$api_client       = new Api_Client();
		$cache            = new Cache();
		$multilingual     = new Multilingual();

		( new Assets() )->register();

		$this->license_manager = new License_Manager(
			new License_Client( $api_client ),
			$action_scheduler,
			$capabilities
		);
		$this->license_manager->register();

		$modules = array(
			new Omnibus_Module( $woocommerce, $action_scheduler, $cache, $multilingual ),
			new Precontractuel_Module( $woocommerce ),
		);

		/**
		 * Lets a companion plugin (wc-conformite-fr-pro) register additional
		 * modules using this plugin's own shared services, instead of
		 * duplicating the license manager, capabilities helper, WooCommerce
		 * helper and API client. This plugin has no opinion on whether such
		 * a companion is installed - modules simply don't appear if it isn't.
		 *
		 * @param Module_Interface[] $modules         Modules registered so far.
		 * @param License_Manager    $license_manager Shared license manager.
		 * @param Capabilities       $capabilities    Shared capabilities helper.
		 * @param WooCommerce        $woocommerce     Shared WooCommerce helper.
		 * @param Api_Client         $api_client      Shared API client.
		 */
		$modules = apply_filters( 'wccfr_modules', $modules, $this->license_manager, $capabilities, $woocommerce, $api_client );

		$this->module_loader = new Module_Loader( $modules );
		$this->module_loader->register();

		$precontractual_page = new Paid_Options_Admin( new Paid_Options_Scanner(), $capabilities, $action_scheduler );
		$precontractual_page->register();

		$score_calculator = new Score_Calculator( $woocommerce, $this->license_manager, $this->module_loader, new Price_History_Table() );
		$settings_page    = new Settings_Page( $capabilities, $this->license_manager, $this->module_loader );
		$help_page        = new Help_Page( $capabilities, $this->license_manager, $this->module_loader );
		$dashboard        = new Dashboard_Page( $capabilities, $woocommerce, $this->license_manager, $score_calculator, $precontractual_page, new Locked_Preview() );
		$dashboard->register();

		( new Admin_Menu( $capabilities, $dashboard, $settings_page, $help_page, $precontractual_page ) )->register();

		/**
		 * Lets a companion plugin (wc-conformite-fr-pro) wire up anything
		 * beyond module registration once this plugin has finished booting -
		 * its own private update checker, for instance - using the same
		 * shared services handed to the 'wccfr_modules' filter above.
		 *
		 * @param License_Manager $license_manager Shared license manager.
		 * @param Capabilities    $capabilities    Shared capabilities helper.
		 * @param WooCommerce     $woocommerce     Shared WooCommerce helper.
		 * @param Api_Client      $api_client      Shared API client.
		 */
		do_action( 'wccfr_booted', $this->license_manager, $capabilities, $woocommerce, $api_client );
	}

	/**
	 * Returns the module loader.
	 */
	public function modules(): Module_Loader {
		return $this->module_loader;
	}

	/**
	 * Returns the license manager.
	 */
	public function license(): License_Manager {
		return $this->license_manager;
	}

	/**
	 * Private constructor: use instance() instead.
	 */
	private function __construct() {}
}
