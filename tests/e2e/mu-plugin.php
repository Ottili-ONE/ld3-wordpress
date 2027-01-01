<?php
/**
 * Test helper for the end-to-end tests. Runs only inside the throwaway WordPress that tests/e2e/server.mjs starts and
 * is not part of the released plugin. It switches third-party plugins and reads what a visitor would see.
 */

// All in One SEO uses MySQL's LAST_INSERT_ID( value ), which the SQLite database of this test site does not know.
if ( isset( $GLOBALS['@pdo'] ) && $GLOBALS['@pdo'] instanceof PDO ) {
	$GLOBALS['@pdo']->sqliteCreateFunction(
		'LAST_INSERT_ID',
		static function ( $value = null ) {
			return $value ?? $GLOBALS['@pdo']->lastInsertId();
		}
	);
}

add_action(
	'rest_api_init',
	static function (): void {
		$open = static function (): bool {
			return defined( 'LD3_E2E' ) && LD3_E2E;
		};
		register_rest_route(
			'ld3-e2e/v1',
			'/plugins',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function ( WP_REST_Request $request ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
					$keep = array( 'ld3-wordpress/ld3-wordpress.php' );
					$drop = array_diff( (array) get_option( 'active_plugins', array() ), $keep, (array) $request['active'] );
					deactivate_plugins( array_values( $drop ), true );
					foreach ( (array) $request['active'] as $plugin ) {
						$done = activate_plugin( $plugin, '', false, false );
						if ( is_wp_error( $done ) ) {
							return $done;
						}
					}
					return array( 'active' => get_option( 'active_plugins' ) );
				},
			)
		);
		register_rest_route(
			'ld3-e2e/v1',
			'/option',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( $request->has_param( 'value' ) ) {
						update_option( $request['name'], $request['value'], false );
					}
					if ( $request['delete'] ) {
						delete_option( $request['name'] );
					}
					return array( 'value' => get_option( $request['name'], null ) );
				},
			)
		);
		register_rest_route(
			'ld3-e2e/v1',
			'/log',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function ( WP_REST_Request $request ) {
					$file  = WP_CONTENT_DIR . '/debug.log';
					$lines = is_readable( $file ) ? file( $file, FILE_IGNORE_NEW_LINES ) : array();
					$grep  = (string) $request['grep'];
					return array( 'lines' => array_slice( array_values( array_filter( $lines, static function ( $line ) use ( $grep ) { return '' === $grep || false !== stripos( $line, $grep ); } ) ), -40 ) );
				},
			)
		);
		// Runs uninstall.php without deleting the plugin: its folder is the mounted source code.
		register_rest_route(
			'ld3-e2e/v1',
			'/uninstall',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function () {
					global $wpdb;
					define( 'WP_UNINSTALL_PLUGIN', 'ld3-wordpress/ld3-wordpress.php' );
					require WP_PLUGIN_DIR . '/ld3-wordpress/uninstall.php';
					return array( 'left' => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%ld3_connector%'" ) );
				},
			)
		);
		register_rest_route(
			'ld3-e2e/v1',
			'/hash',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function ( WP_REST_Request $request ) {
					return array( 'hash' => wp_hash_password( $request['text'] ) );
				},
			)
		);
		register_rest_route(
			'ld3-e2e/v1',
			'/user',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => static function ( WP_REST_Request $request ) {
					$id = username_exists( $request['name'] );
					return array( 'id' => $id ? $id : wp_insert_user( array( 'user_login' => $request['name'], 'user_pass' => $request['pass'], 'role' => $request['role'] ) ) );
				},
			)
		);
	}
);

// Takes single rights away from everybody, as multisite or a hardened website does.
add_filter(
	'map_meta_cap',
	static function ( array $caps, string $cap ): array {
		return in_array( $cap, (array) get_option( 'ld3_e2e_denied_caps', array() ), true ) ? array( 'do_not_allow' ) : $caps;
	},
	10,
	2
);

// What page builders leave in the post meta.
add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'ld3-e2e/v1',
			'/meta',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function (): bool {
					return defined( 'LD3_E2E' ) && LD3_E2E;
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					foreach ( (array) $request['meta'] as $key => $value ) {
						update_post_meta( (int) $request['id'], $key, wp_slash( $value ) );
					}
					return array( 'done' => true );
				},
			)
		);
	}
);

// A bridge the way a third-party plugin adds one, see docs/bridges.md.
add_action(
	'ld3_connector_register_bridges',
	static function ( $registry ): void {
		$registry->add(
			new class() extends Ottili\LD3\Connector\Bridge\Bridge {
				public function id(): string {
					return 'demo';
				}
				public function label(): string {
					return 'Demo';
				}
				public function kind(): string {
					return 'test';
				}
				public function is_active(): bool {
					return true;
				}
				public function actions(): array {
					$answer = static function ( array $args ) {
						return 2 * ( $args['number'] ?? 0 );
					};
					return array(
						'double' => array(
							'label'      => 'Double a number',
							'args'       => array( 'number' => array( 'type' => 'integer', 'required' => true ) ),
							'permission' => static function (): bool {
								return current_user_can( 'edit_posts' );
							},
							'callback'   => $answer,
						),
						'open'   => array( 'label' => 'Has no permission check', 'callback' => $answer ),
					);
				}
			}
		);
	}
);

add_action( 'init', static function (): void {
	if ( taxonomy_exists( 'post_tag' ) && post_type_exists( 'tribe_events' ) ) {
		register_taxonomy_for_object_type( 'post_tag', 'tribe_events' );
	}
}, 99 );

// What a broken third-party plugin does to a page. Only for LD3 Sites: WordPress's own interface would answer with 500.
add_shortcode(
	'ld3_e2e_broken',
	static function (): string {
		if ( false === strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/ld3/v1/sites' ) ) {
			return '';
		}
		ob_start();
		throw new RuntimeException( 'broken shortcode' );
	}
);
