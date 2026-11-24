<?php
/**
 * LD3 Connector Plugin for WordPress
 *
 * Plugin Name: LD3 Connector
 * Plugin URI: https://github.com/Ottili-ONE/ld3-wordpress
 * Description: Connects WordPress posts to the Ottili LD3 platform (ld3.ottili.dev): the mini dashboard shows the connection status, settings and a one-click path to LD3.
 * Version: 1.0.0
 * Author: Ottili-ONE
 * Author URI: https://github.com/Ottili-ONE
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: ld3-connector
 * Domain Path: /languages
 *
 * Requires PHP: 7.4
 * Tested up to: 6.8
 * Requires at least: 6.0
 *
 * @package ld3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Silence when accessed directly from a browser or outside of WordPress.
}

/**
 * Load the plugin main class.
 */
function ld3_connector_load_plugin() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-ld3-connector.php';
}
add_action( 'plugins_loaded', 'ld3_connector_load_plugin', 0 );

/**
 * Fire the plugin load action once classes are available.
 *
 * @since 1.0.0
 */
function ld3_connector_init() {
	if ( ! function_exists( 'ld3_connector_get_instance' ) ) {
		return;
	}
	LD3_Connector::get_instance();
}
add_action( 'plugins_loaded', 'ld3_connector_init', 999 );
