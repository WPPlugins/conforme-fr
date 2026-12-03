<?php
/**
 * Plugin uninstall routine.
 *
 * @package WCCFR
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wccfr_settings = get_option( 'wccfr_settings', array() );

if ( empty( $wccfr_settings['delete_data_on_uninstall'] ) ) {
	return;
}

delete_option( 'wccfr_settings' );
delete_option( 'wccfr_version' );
delete_option( 'wccfr_license_state' );
delete_option( 'wccfr_enabled_modules' );
delete_option( 'wccfr_accessibility_statement' );
delete_option( 'wccfr_accessibility_scan' );
delete_option( 'wccfr_legal_pages_page_ids' );
delete_option( 'wccfr_omnibus_initial_snapshot_enqueued' );
delete_option( 'wccfr_omnibus_last_snapshot_at' );
delete_option( 'wccfr_omnibus_missing_reference' );
delete_option( 'wccfr_precontractuel_paid_options_scan' );
delete_option( 'wccfr_precontractuel_paid_options_dismissed' );
delete_metadata( 'user', 0, 'wccfr_dashboard_intro_dismissed', '', true );

if ( is_multisite() ) {
	delete_site_option( 'wccfr_network_settings' );
}

global $wpdb;

$wccfr_price_history_table = $wpdb->prefix . 'wccfr_price_history';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin's own table, on request only.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wccfr_price_history_table ) );

$wccfr_agec_meta_keys = array(
	'_wccfr_agec_triman_enabled',
	'_wccfr_agec_sorting_instructions',
	'_wccfr_agec_repairability_index',
	'_wccfr_agec_durability_index',
	'_wccfr_agec_recycled_materials',
	'_wccfr_agec_hazardous_substances',
	'_wccfr_agec_rep_identifier',
	'_wccfr_agec_detail_url',
	'_wccfr_agec_extra_info',
);

$wccfr_agec_meta_placeholders = implode( ',', array_fill( 0, count( $wccfr_agec_meta_keys ), '%s' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for every product, on request only.
$wpdb->query(
	$wpdb->prepare(
		// One %s per meta key: the placeholders hold only those markers.
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ({$wccfr_agec_meta_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wccfr_agec_meta_keys
	)
);
