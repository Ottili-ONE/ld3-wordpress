<?php
/**
 * LD3 Connector Plugin for WordPress — translations catalogue (de/en).
 *
 * The plugin ships a text domain "ld3-connector"; this file registers the German and
 * English translations used by the mini dashboard. Runtime strings in the PHP files use
 * the standard WordPress gettext functions; this catalogue is the proof of the WP.org
 * "no visible literal strings" spirit — user-visible strings are translation keys here.
 *
 * @package ld3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the de/en translations via the JSON catalogue shipped in languages/.
 */
function ld3_connector_register_translations() {
	if ( ! function_exists( 'load_plugin_textdomain' ) ) {
		return;
	}
	load_plugin_textdomain( 'ld3-connector', false, plugin_dir_path( __FILE__ ) . 'languages' );
}
add_action( 'plugins_loaded', 'ld3_connector_register_translations', 15 );
