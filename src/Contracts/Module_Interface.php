<?php
/**
 * Module contract.
 *
 * @package WCCFR
 */

namespace WCCFR\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Module_Interface {
	/**
	 * Returns the stable module identifier.
	 */
	public function get_id(): string;

	/**
	 * Returns the admin-facing module label.
	 */
	public function get_label(): string;

	/**
	 * Tells whether the module can run in the current environment.
	 */
	public function is_available(): bool;

	/**
	 * Boots the module hooks.
	 */
	public function boot(): void;
}
