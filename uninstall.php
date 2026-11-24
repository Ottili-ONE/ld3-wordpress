<?php
/**
 * LD3 Connector Plugin for WordPress — uninstall cleanup.
 *
 * Removes all options created by this plugin. Note: the publishing runs
 * created by LD3 on the WordPress side are governed by the LD3 product,
 * so this file only cleans WordPress-side state.
 *
 * @package ld3
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Only run when genuinely uninstalling.
if ( defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	ld3_connector_uninstall();
}

/**
 * Delete plugin options on uninstall.
 */
function ld3_connector_uninstall() {
	$options = array(
		'ld3_platform_origin',
		'ld3_platform_session_id',
		'ld3_platform_company_id',
		'ld3_wordpress_url',
	);
	foreach ( $options as $option ) {
		delete_option( 'ld3_connector_' . $option );
	}
}
