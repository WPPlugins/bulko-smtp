<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package BulkoSMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete options, user meta, transients and the log table for the current site.
 *
 * @return void
 */
function bulko_smtp_uninstall_site() {
	global $wpdb;

	delete_option( 'bulko_smtp_settings' );
	delete_option( 'bulko_smtp_db_version' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table.
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'bulko_smtp_log' ) . '`' );

	$user_ids = get_users(
		array(
			'fields'   => 'ID',
			'meta_key' => 'bulko_smtp_notice_dismissed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once on uninstall.
		)
	);
	foreach ( $user_ids as $user_id ) {
		delete_user_meta( $user_id, 'bulko_smtp_notice_dismissed' );
		delete_transient( 'bulko_smtp_result_' . $user_id );
	}
}

if ( is_multisite() ) {
	$bulko_smtp_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $bulko_smtp_sites as $bulko_smtp_site_id ) {
		switch_to_blog( $bulko_smtp_site_id );
		bulko_smtp_uninstall_site();
		restore_current_blog();
	}
} else {
	bulko_smtp_uninstall_site();
}
