<?php
/**
 * Uninstall cleanup for Cokama Search & Replace.
 *
 * Removes the undo table and every cokama_sr_* option on every site.
 *
 * @package Cokama\SearchReplace
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

/**
 * Delete this plugin's options on the current site.
 *
 * @return void
 */
function cokama_sr_uninstall_site() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'cokama_sr_' ) . '%',
			$wpdb->esc_like( '_transient_cokama_sr_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_cokama_sr_' ) . '%'
		)
	);
	foreach ( (array) $names as $name ) {
		delete_option( (string) $name );
	}
}

if ( is_multisite() ) {
	$cokama_sr_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $cokama_sr_sites as $cokama_sr_site_id ) {
		switch_to_blog( (int) $cokama_sr_site_id );
		cokama_sr_uninstall_site();
		restore_current_blog();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$cokama_sr_site_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'cokama_sr_' ) . '%'
		)
	);
	foreach ( (array) $cokama_sr_site_options as $cokama_sr_site_option ) {
		delete_site_option( (string) $cokama_sr_site_option );
	}
} else {
	cokama_sr_uninstall_site();
	delete_site_option( 'cokama_sr_db_version' );
}

$cokama_sr_table = $wpdb->base_prefix . 'cokama_sr_backup';
$wpdb->query( "DROP TABLE IF EXISTS `{$cokama_sr_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table/identifiers are prefixed or quoted; values prepared.
