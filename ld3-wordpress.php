<?php
/**
 * Plugin Name:       LD3 Connector
 * Plugin URI:        https://github.com/Ottili-ONE/ld3-wordpress
 * Description:       Connects this website to LD3 by Ottili ONE: publishing, SEO data and events from LD3, and the most important LD3 controls right here in WordPress.
 * Version:           1.0.0-beta.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Ottili ONE
 * Author URI:        https://github.com/Ottili-ONE
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       ld3-connector
 * Domain Path:       /languages
 *
 * @package Ottili\LD3\Connector
 */

defined( 'ABSPATH' ) || exit;

define( 'LD3_CONNECTOR_VERSION', '1.0.0-beta.1' );
define( 'LD3_CONNECTOR_FILE', __FILE__ );
define( 'LD3_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'LD3_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );

require_once LD3_CONNECTOR_DIR . 'src/Autoloader.php';
Ottili\LD3\Connector\Autoloader::register( LD3_CONNECTOR_DIR . 'src' );

/** The running plugin. Other plugins use this to reach the services, e.g. `ld3_connector()->bridges()`. */
function ld3_connector(): Ottili\LD3\Connector\Plugin {
	return Ottili\LD3\Connector\Plugin::instance();
}

ld3_connector()->boot();
