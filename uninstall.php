<?php
/**
 * Uninstall routine for Clariway Accessibility Audit.
 *
 * Removes all plugin database tables and options when the plugin is deleted.
 *
 * @package ClariwayAccessibilityAudit
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin tables and options for the current site.
 *
 * @return void
 */
function clariway_uninstall_current_site() {
	global $wpdb;

	$clariway_scans_table    = $wpdb->prefix . 'clariway_scans';
	$clariway_findings_table = $wpdb->prefix . 'clariway_findings';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $clariway_findings_table ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $clariway_scans_table ) );

	delete_option( 'clariway_db_version' );
	delete_option( 'clariway_settings' );
	delete_option( 'clariway_statement_settings' );
	delete_option( 'clariway_manual_checklist' );
}

if ( is_multisite() ) {
	$clariway_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $clariway_site_ids as $clariway_site_id ) {
		switch_to_blog( (int) $clariway_site_id );
		clariway_uninstall_current_site();
		restore_current_blog();
	}
} else {
	clariway_uninstall_current_site();
}
