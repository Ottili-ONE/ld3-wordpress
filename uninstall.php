<?php
/** Uninstall cleanup for LD3 Connector. @package ld3-connector */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
$options = array(
	'ld3_connector_origin',
	'ld3_connector_company_id',
	'ld3_connector_session_id',
	'ld3_connector_token_hash',
	'ld3_connector_token_user_id',
	'ld3_connector_token_created_at',
	'ld3_connector_activity',
	'ld3_connector_notice_dismissed',
	// Legacy.
	'ld3_connector_ld3_platform_origin',
	'ld3_connector_ld3_platform_company_id',
	'ld3_connector_ld3_platform_session_id',
	'ld3_connector_ld3_wordpress_url',
	'ld3_connector_activity_log',
	'ld3_connector_first_visit',
	'ld3_connector_welcome_dismissed',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

// Remove pending, one-time connect states and their atomic exchange claims. Collect state keys from
// cron before clearing it: a persistent object cache may keep transients without options-table rows.
$pending_states = array();
$claim_options  = array();
if ( function_exists( '_get_cron_array' ) ) {
	$crons = _get_cron_array();
	foreach ( (array) $crons as $hooks ) {
		if ( empty( $hooks['ld3_connector_cleanup_claim'] ) ) {
			continue;
		}
		foreach ( $hooks['ld3_connector_cleanup_claim'] as $event ) {
			$state = isset( $event['args'][0] ) ? (string) $event['args'][0] : '';
			if ( 1 === preg_match( '/^[A-Za-z0-9]{24,64}$/', $state ) ) {
				$pending_states[ $state ] = true;
				$claim_options[ 'ld3_connector_claim_' . $state ] = true;
			}
		}
	}
}

global $wpdb;
if ( isset( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'esc_like' ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'get_col' ) ) {
	$claim_pattern   = $wpdb->esc_like( 'ld3_connector_claim_' ) . '%';
	$pending_pattern = $wpdb->esc_like( '_transient_ld3_connector_pending_' ) . '%';
	$timeout_pattern = $wpdb->esc_like( '_transient_timeout_ld3_connector_pending_' ) . '%';
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$claim_pattern,
			$pending_pattern,
			$timeout_pattern
		)
	);
	foreach ( (array) $names as $name ) {
		if ( 0 === strpos( $name, '_transient_ld3_connector_pending_' ) ) {
			$state = substr( $name, strlen( '_transient_ld3_connector_pending_' ) );
			if ( 1 === preg_match( '/^[A-Za-z0-9]{24,64}$/', $state ) ) {
				$pending_states[ $state ] = true;
			}
		} elseif ( 0 === strpos( $name, '_transient_timeout_ld3_connector_pending_' ) ) {
			$state = substr( $name, strlen( '_transient_timeout_ld3_connector_pending_' ) );
			if ( 1 === preg_match( '/^[A-Za-z0-9]{24,64}$/', $state ) ) {
				$pending_states[ $state ] = true;
			}
		} elseif ( 0 === strpos( $name, 'ld3_connector_claim_' ) ) {
			$claim_options[ $name ] = true;
		}
	}
}
foreach ( array_keys( $pending_states ) as $state ) {
	delete_transient( 'ld3_connector_pending_' . $state );
}
foreach ( array_keys( $claim_options ) as $option ) {
	delete_option( $option );
}
delete_transient( 'ld3_connector_new_token' );
if ( function_exists( 'delete_post_meta_by_key' ) ) {
	delete_post_meta_by_key( '_ld3_answers' );
}
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'ld3_connector_cleanup_claim' );
}
