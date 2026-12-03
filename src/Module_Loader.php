<?php
/**
 * Module loader.
 *
 * @package WCCFR
 */

namespace WCCFR;

use WCCFR\Contracts\Module_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module_Loader {
	/**
	 * Registered modules.
	 *
	 * @var array<string, Module_Interface>
	 */
	private array $modules = array();

	/**
	 * Booted module identifiers.
	 *
	 * @var array<string, bool>
	 */
	private array $booted = array();

	/**
	 * Constructor.
	 *
	 * @param Module_Interface[] $modules Modules to register.
	 */
	public function __construct( array $modules ) {
		foreach ( $modules as $module ) {
			$this->modules[ $module->get_id() ] = $module;
		}
	}

	/**
	 * Boots enabled modules.
	 */
	public function register(): void {
		foreach ( $this->modules as $module ) {
			if ( ! $module->is_available() || ! $this->is_enabled( $module->get_id() ) ) {
				continue;
			}

			$module->boot();
			$this->booted[ $module->get_id() ] = true;
		}
	}

	/**
	 * Returns all modules.
	 *
	 * @return array<string, Module_Interface>
	 */
	public function all(): array {
		return $this->modules;
	}

	/**
	 * Returns whether a module is enabled by settings.
	 */
	public function is_enabled( string $module_id ): bool {
		$enabled = get_option( 'wccfr_enabled_modules', array( 'omnibus', 'precontractuel' ) );

		if ( ! is_array( $enabled ) ) {
			return false;
		}

		return in_array( $module_id, array_map( 'sanitize_key', $enabled ), true );
	}

	/**
	 * Returns whether a module was booted.
	 */
	public function is_booted( string $module_id ): bool {
		return isset( $this->booted[ $module_id ] );
	}
}
