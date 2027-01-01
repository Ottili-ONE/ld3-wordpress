<?php
/**
 * Removes the plugin's settings and both credentials. Posts keep their LD3 package number, so that a later
 * reinstallation still finds them.
 *
 * @package Ottili\LD3\Connector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Cleans up one website. */
function ld3_connector_uninstall_site(): void {
	global $wpdb;
	$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'ld3_connector_' ) . '%',
			$wpdb->esc_like( '_transient_ld3_connector_' ) . '%'
		)
	);
	foreach ( $names as $name ) {
		if ( 0 === strpos( $name, '_transient_' ) ) {
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		} else {
			delete_option( $name );
		}
	}
	delete_transient( 'ld3_connector_overview' );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'ld3_connector_onboarding', '', true );
	delete_post_meta_by_key( '_ld3_marker' );
	delete_post_meta_by_key( '_ld3_sites_ref' );
	wp_clear_scheduled_hook( 'ld3_connector_cleanup_claim' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ld3_connector_site ) {
		switch_to_blog( $ld3_connector_site );
		ld3_connector_uninstall_site();
		restore_current_blog();
	}
} else {
	ld3_connector_uninstall_site();
}
