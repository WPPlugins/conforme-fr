<?php
/**
 * Capability helpers.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Capabilities {
	/**
	 * Returns the capability required to manage the plugin.
	 */
	public function manage_plugin(): string {
		return (string) apply_filters( 'wccfr_manage_plugin_capability', 'manage_options' );
	}
}
