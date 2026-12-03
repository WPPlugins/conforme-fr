<?php
/**
 * Block editor asset metadata.
 *
 * @package WCCFR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-block-editor', 'wp-blocks', 'wp-element', 'wp-server-side-render' ),
	'version'      => '1.0.0',
);
