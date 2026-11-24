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
