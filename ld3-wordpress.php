<?php
/**
 * Plugin Name:       LD3 Connector
 * Plugin URI:        https://github.com/Ottili-One/ld3-wordpress
 * Description:       Connects WordPress to LD3 (Ottili). Mini dashboard for status, settings, and one-click redirect to LD3.
 * Version:           1.0.0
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

define( 'LD3_CONNECTOR_VERSION', '1.0.0' );
define( 'LD3_CONNECTOR_FILE', __FILE__ );
define( 'LD3_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'LD3_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );
define( 'LD3_CONNECTOR_SLUG', 'ld3-connector' );
define( 'LD3_CONNECTOR_DEFAULT_ORIGIN', 'https://ld3.ottili.dev' );

require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-api-client.php';
require_once LD3_CONNECTOR_DIR . 'includes/class-ld3-connector.php';

function ld3_connector() {
	return LD3_Connector::get_instance();
}

add_action( 'plugins_loaded', 'ld3_connector' );

register_activation_hook( __FILE__, function () {
	if ( false === get_option( 'ld3_connector_origin' ) ) {
		add_option( 'ld3_connector_origin', LD3_CONNECTOR_DEFAULT_ORIGIN );
	}
	if ( false === get_option( 'ld3_connector_activity' ) ) {
		add_option( 'ld3_connector_activity', array() );
	}
} );
