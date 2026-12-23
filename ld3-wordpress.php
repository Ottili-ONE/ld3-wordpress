<?php
/**
 * Plugin Name:       LD3 Connector
 * Plugin URI:        https://github.com/Ottili-One/ld3-wordpress
 * Description:       A secure LD3 integration for publishing, content discovery, media, SEO metadata and diagnostics.
 * Version:           0.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Ottili-ONE
 * Author URI:        https://github.com/Ottili-ONE
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       ld3-connector
 * Domain Path:       /languages
 *
 * @package ld3-connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LD3 WordPress connector service (the BFF that exposes /wp-json/ld3/v1).
 * Define LD3_CONNECTOR_DEFAULT_ORIGIN in wp-config.php to point a local dev site at localhost.
 */
if ( ! defined( 'LD3_CONNECTOR_DEFAULT_ORIGIN' ) ) {
	define( 'LD3_CONNECTOR_DEFAULT_ORIGIN', 'https://wordpress.ld3.ottili.one' );
}
/** Platform front door for the OIDC login redirect. */
define( 'LD3_CONNECTOR_PLATFORM_ORIGIN', 'https://platform.ottili.one' );
/** Keycloak / identity authority behind the Platform (informational). */
define( 'LD3_CONNECTOR_AUTH_ORIGIN', 'https://auth.ottili.one' );

define( 'LD3_CONNECTOR_VERSION', '0.3.0' );
define( 'LD3_CONNECTOR_FILE', __FILE__ );
define( 'LD3_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'LD3_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );
define( 'LD3_CONNECTOR_SLUG', 'ld3-connector' );

require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-api-client.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-seo-integration.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-siteorigin-integration.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-wordpress-api.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-events-calendar-api.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-answer-engines.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-connector.php';

/**
 * Get the plugin instance.
 *
 * @return LD3_Connector
 */
function ld3_connector() {
	return LD3_Connector::get_instance();
}
add_action( 'plugins_loaded', 'ld3_connector' );

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( 'ld3_connector_origin' ) ) {
			add_option( 'ld3_connector_origin', LD3_CONNECTOR_DEFAULT_ORIGIN );
		}
		if ( false === get_option( 'ld3_connector_activity' ) ) {
			add_option( 'ld3_connector_activity', array() );
		}
	}
);
