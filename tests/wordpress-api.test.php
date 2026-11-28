<?php
/** Standalone tests for the WordPress discovery and publication REST layer. */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'LD3_CONNECTOR_VERSION', '0.1.0' );

$GLOBALS['ld3_actions'] = array();
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['ld3_actions'][ $hook ][] = $callback;
}
class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
}
class WP_Error {
	private $code;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code = $code;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
class WPSEO_Meta {
	public static function set_value( $key, $value, $post_id ) { $GLOBALS['ld3_seo_meta'][ (int) $post_id ][ $key ] = $value; }
	public static function get_value( $key, $post_id ) { return $GLOBALS['ld3_seo_meta'][ (int) $post_id ][ $key ] ?? ''; }
}
function wp_has_ability( $name ) {
	return ! empty( $GLOBALS['ld3_yoast_abilities_enabled'] ) && in_array( $name, array( 'yoast-seo/get-post-seo-data', 'yoast-seo/update-post-seo-data' ), true );
}
function wp_get_ability( $name ) {
	return wp_has_ability( $name ) ? new stdClass() : null;
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = '' ) { return $message; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function rest_ensure_response( $value ) { return $value; }
function rest_url( $path = '' ) { return 'https://wordpress.example/wp-json/' . ltrim( $path, '/' ); }
function esc_url_raw( $value, $protocols = array( 'http', 'https' ) ) { return (string) $value; }
function get_site_option( $key, $default = false ) { return $default; }
function get_option( $key, $default = false ) {
	if ( 'active_plugins' === $key ) {
		return $GLOBALS['ld3_active_plugins'] ?? array( 'wordpress-seo/wp-seo.php' );
	}
	if ( 'permalink_structure' === $key ) {
		return '/%postname%/';
	}
	return $default;
}
function get_post_types( $args = array(), $output = 'names' ) {
	$types = array(
		'post' => array(
			'name' => 'post', 'label' => 'Posts', 'singular' => 'Post', 'rest_base' => 'posts',
			'hierarchical' => false, 'public' => true, 'edit_cap' => 'edit_posts',
			'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields' ),
			'cap' => (object) array(
				'edit_posts' => 'edit_posts', 'create_posts' => 'create_posts',
				'edit_others_posts' => 'edit_others_posts', 'publish_posts' => 'publish_posts',
				'delete_posts' => 'delete_posts',
			),
			'labels' => (object) array( 'name' => 'Posts', 'singular_name' => 'Post' ),
		),
		'page' => array(
			'name' => 'page', 'label' => 'Pages', 'singular' => 'Page', 'rest_base' => 'pages',
			'hierarchical' => true, 'public' => true, 'edit_cap' => 'edit_pages',
			'supports' => array( 'title', 'editor', 'thumbnail', 'author' ),
			'cap' => (object) array(
				'edit_posts' => 'edit_pages', 'create_posts' => 'create_pages',
				'edit_others_posts' => 'edit_others_pages', 'publish_posts' => 'publish_pages',
				'delete_posts' => 'delete_pages',
			),
			'labels' => (object) array( 'name' => 'Pages', 'singular_name' => 'Page' ),
		),
		'book' => array(
			'name' => 'book', 'label' => 'Books', 'singular' => 'Book', 'rest_base' => 'library',
			'hierarchical' => false, 'public' => true, 'edit_cap' => 'edit_books',
			'supports' => array( 'title', 'editor', 'custom-fields' ),
			'cap' => (object) array(
				'edit_posts' => 'edit_books', 'create_posts' => 'create_books',
				'edit_others_posts' => 'edit_others_books', 'publish_posts' => 'publish_books',
				'delete_posts' => 'delete_books',
			),
			'labels' => (object) array( 'name' => 'Books', 'singular_name' => 'Book' ),
		),
	);
	if ( 'names' === $output ) {
		return array_keys( $types );
	}
	$result = array();
	foreach ( $types as $name => $type ) {
		$result[ $name ] = (object) $type;
		$result[ $name ]->name = $name;
		$result[ $name ]->labels = $type['labels'];
	}
	return $result;
}
function get_post_type_object( $post_type ) {
	$types = get_post_types( array(), 'objects' );
	return $types[ $post_type ] ?? null;
}
function get_taxonomies( $args = array(), $output = 'names' ) {
	return array(
		'category' => (object) array(
			'name' => 'category', 'labels' => (object) array( 'name' => 'Categories' ),
			'rest_base' => 'categories', 'hierarchical' => true,
			'object_type' => array( 'post' ), 'cap' => (object) array( 'assign_terms' => 'edit_posts' ),
		),
		'book_genre' => (object) array(
			'name' => 'book_genre', 'labels' => (object) array( 'name' => 'Genres' ),
			'rest_base' => 'genres', 'hierarchical' => false,
			'object_type' => array( 'book' ), 'cap' => (object) array( 'assign_terms' => 'edit_books' ),
		),
		'book_readonly' => (object) array(
			'name' => 'book_readonly', 'labels' => (object) array( 'name' => 'Read-only taxonomy' ),
			'rest_base' => 'book-readonly', 'hierarchical' => false,
			'object_type' => array( 'book' ), 'cap' => (object) array( 'assign_terms' => 'manage_book_terms' ),
		),
		'private_tax' => (object) array(
			'name' => 'private_tax', 'labels' => (object) array( 'name' => 'Private' ),
			'rest_base' => 'private-tax', 'hierarchical' => false,
			'object_type' => array( 'private_note' ), 'cap' => (object) array( 'assign_terms' => 'edit_posts' ),
		),
	);
}
function post_type_supports( $type, $feature ) {
	return in_array( $feature, get_post_types( array(), 'objects' )[ $type ]->supports ?? array(), true );
}
function current_user_can( $capability, $object_id = null ) {
	if ( isset( $GLOBALS['ld3_test_caps'] ) && array_key_exists( $capability, $GLOBALS['ld3_test_caps'] ) ) {
		return (bool) $GLOBALS['ld3_test_caps'][ $capability ];
	}
	if ( 'edit_post' === $capability ) {
		return in_array( (int) $object_id, array( 31, 32, 33 ), true );
	}
	return in_array( $capability, array( 'edit_posts', 'edit_pages', 'edit_books', 'create_posts', 'create_pages', 'create_books', 'upload_files', 'publish_posts', 'publish_pages', 'publish_books', 'delete_posts', 'delete_pages', 'delete_books', 'manage_options', 'list_users', 'edit_others_posts' ), true );
}
function user_can( $user_id, $capability, $object_id = null ) {
	return 77 === (int) $user_id && current_user_can( $capability, $object_id );
}
function register_post_meta( $post_type, $key, $args ) {
	$GLOBALS['ld3_registered_meta'][] = array( 'post_type' => $post_type, 'key' => $key, 'args' => $args );
}
function register_rest_field( $post_type, $field, $args ) {
	$GLOBALS['ld3_registered_fields'][] = array( 'post_type' => $post_type, 'field' => $field, 'args' => $args );
}
function register_rest_route( $namespace, $route, $args ) {
	$GLOBALS['ld3_registered_routes'][] = array( 'namespace' => $namespace, 'route' => $route, 'args' => $args );
}
function wp_get_current_user() {
	return (object) array( 'ID' => 77, 'display_name' => 'Editorial user', 'user_nicename' => 'editorial-user' );
}
function get_users( $args = array() ) {
	$GLOBALS['ld3_get_users_calls'][] = $args;
	return array(
		(object) array( 'ID' => 77, 'display_name' => 'Editorial user', 'user_nicename' => 'editorial-user' ),
		(object) array( 'ID' => 88, 'display_name' => 'Other user', 'user_nicename' => 'other-user' ),
	);
}
function get_posts( $args = array() ) {
	$GLOBALS['ld3_last_query'] = $args;
	$GLOBALS['ld3_query_log'][] = $args;
	if ( isset( $GLOBALS['ld3_lookup_responses'] ) && ! empty( $GLOBALS['ld3_lookup_responses'] ) ) {
		return array_shift( $GLOBALS['ld3_lookup_responses'] );
	}
	return $GLOBALS['ld3_lookup_ids'] ?? array( 31 );
}
function get_current_user_id() { return 77; }
function get_post( $id ) {
	$posts = array(
		31 => (object) array( 'ID' => 31, 'post_type' => 'post', 'post_status' => 'draft', 'post_name' => 'ld3-article' ),
		32 => (object) array( 'ID' => 32, 'post_type' => 'post', 'post_status' => 'draft', 'post_name' => 'other-article' ),
		33 => (object) array( 'ID' => 33, 'post_type' => 'page', 'post_status' => 'draft', 'post_name' => 'custom-page' ),
	);
	return $posts[ (int) $id ] ?? null;
}
function get_post_meta( $post_id, $key, $single = true ) {
	$default = array( 'ld3_package_id' => 'package_123', 'ld3_version_id' => 'version_456' );
	return $GLOBALS['ld3_post_meta'][ (int) $post_id ][ $key ] ?? ( $default[ $key ] ?? '' );
}
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['ld3_post_meta'][ (int) $post_id ][ $key ] = $value;
	return true;
}
function get_the_title( $post ) { return 'LD3 article'; }
function get_permalink( $post ) { return 'https://wordpress.example/ld3-article/'; }
function get_post_modified_time( $format, $gmt, $post ) { return '2026-11-28T19:00:00+00:00'; }
function get_bloginfo( $key ) { return '6.8'; }
function get_site_url() { return 'https://wordpress.example'; }
function home_url( $path = '' ) { return 'https://wordpress.example' . $path; }
function get_locale() { return 'de_DE'; }
function wp_timezone_string() { return 'Europe/Berlin'; }
function is_ssl() { return true; }

$GLOBALS['ld3_registered_meta'] = array();
$GLOBALS['ld3_registered_fields'] = array();
$GLOBALS['ld3_post_meta'] = array();
$GLOBALS['ld3_get_users_calls'] = array();
$GLOBALS['ld3_registered_routes'] = array();

require __DIR__ . '/../includes/class-ld3-seo-integration.php';
require __DIR__ . '/../includes/class-ld3-wordpress-api.php';

$tests = 0;
$failures = array();
function api_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

$api = new LD3_WordPress_API();
$api->register_integration_hooks();
api_expect( 'the delivery metadata registration hook is installed', true, isset( $GLOBALS['ld3_actions']['init'] ) );
api_expect( 'the REST discovery routes are registered after WordPress REST initialization', true, isset( $GLOBALS['ld3_actions']['rest_api_init'] ) );

$api->register_delivery_meta();
api_expect( 'LD3 package and version metadata are registered on all three REST content types', 6, count( $GLOBALS['ld3_registered_meta'] ) );
api_expect( 'package correlation metadata is registered on posts', 'ld3_package_id', $GLOBALS['ld3_registered_meta'][0]['key'] );
api_expect( 'version correlation metadata is registered on custom post types', 'ld3_version_id', $GLOBALS['ld3_registered_meta'][5]['key'] );
api_expect( 'correlation metadata is exposed through WP REST', true, $GLOBALS['ld3_registered_meta'][0]['args']['show_in_rest'] );
api_expect( 'correlation metadata is single-valued', true, $GLOBALS['ld3_registered_meta'][0]['args']['single'] );
api_expect( 'correlation metadata denies a different user', false, $GLOBALS['ld3_registered_meta'][0]['args']['auth_callback']( true, 'ld3_package_id', 31, 88 ) );
api_expect( 'correlation metadata permits its editing user', true, $GLOBALS['ld3_registered_meta'][0]['args']['auth_callback']( true, 'ld3_package_id', 31, 77 ) );
api_expect( 'new custom post metadata uses that post type\'s edit capability', true, $GLOBALS['ld3_registered_meta'][4]['args']['auth_callback']( true, 'ld3_package_id', 0, 77 ) );
api_expect( 'new custom post metadata rejects users without that post type\'s edit capability', false, $GLOBALS['ld3_registered_meta'][4]['args']['auth_callback']( true, 'ld3_package_id', 0, 88 ) );
api_expect( 'a REST-enabled post type without custom-fields receives the restricted LD3 meta field', 1, count( $GLOBALS['ld3_registered_fields'] ) );
api_expect( 'the restricted meta field is registered only for post types without native custom-fields support', 'page', $GLOBALS['ld3_registered_fields'][0]['post_type'] );
api_expect( 'the fallback meta schema exposes only the two LD3 correlation fields', array( 'ld3_package_id', 'ld3_version_id' ), array_keys( $GLOBALS['ld3_registered_fields'][0]['args']['schema']['properties'] ) );
$ld3_meta_field = $GLOBALS['ld3_registered_fields'][0]['args'];
api_expect( 'the restricted meta fallback reads package and version IDs', array( 'ld3_package_id' => 'package_123', 'ld3_version_id' => 'version_456' ), $ld3_meta_field['get_callback']( array( 'id' => 33 ) ) );
api_expect( 'the fallback updates only package and version IDs for the exact post type', true, $ld3_meta_field['update_callback']( array( 'ld3_package_id' => 'package_789', 'ld3_version_id' => 'version_999' ), (object) array( 'ID' => 33 ) ) );
api_expect( 'the fallback stores only the requested package ID', 'package_789', get_post_meta( 33, 'ld3_package_id', true ) );
api_expect( 'the fallback stores only the requested version ID', 'version_999', get_post_meta( 33, 'ld3_version_id', true ) );
$meta_extra = $ld3_meta_field['update_callback']( array( 'arbitrary_private_meta' => 'not allowed' ), (object) array( 'ID' => 33 ) );
api_expect( 'the fallback rejects arbitrary third-party post meta', true, is_wp_error( $meta_extra ) );
$meta_partial = $ld3_meta_field['update_callback']( array( 'ld3_package_id' => 'must-not-commit', 'arbitrary_private_meta' => 'not allowed' ), (object) array( 'ID' => 33 ) );
api_expect( 'the fallback validates the complete metadata patch before writing any field', true, is_wp_error( $meta_partial ) );
api_expect( 'an invalid later field cannot leave an earlier correlation field partially changed', 'package_789', get_post_meta( 33, 'ld3_package_id', true ) );
$meta_wrong_type = $ld3_meta_field['update_callback']( array( 'ld3_package_id' => 'wrong-type' ), (object) array( 'ID' => 31 ) );
api_expect( 'the fallback rejects posts belonging to another post type', true, is_wp_error( $meta_wrong_type ) );
$GLOBALS['ld3_test_caps'] = array( 'edit_post' => false );
$meta_denied = $ld3_meta_field['update_callback']( array( 'ld3_package_id' => 'forbidden' ), (object) array( 'ID' => 33 ) );
api_expect( 'the fallback enforces the exact post edit capability', true, is_wp_error( $meta_denied ) );
api_expect( 'the fallback hides correlation IDs from a user without edit permission', array(), $ld3_meta_field['get_callback']( array( 'id' => 33 ) ) );
unset( $GLOBALS['ld3_test_caps'] );

$api->register_rest_routes();
$route_names = array_column( $GLOBALS['ld3_registered_routes'], 'route' );
api_expect( 'capabilities discovery route is registered', true, in_array( '/capabilities', $route_names, true ) );
api_expect( 'content type discovery route is registered', true, in_array( '/content-types', $route_names, true ) );
api_expect( 'taxonomy discovery route is registered', true, in_array( '/taxonomies', $route_names, true ) );
api_expect( 'author discovery route is registered', true, in_array( '/authors', $route_names, true ) );
api_expect( 'publication read-back route is registered exactly once', 1, count( array_filter( $route_names, function ( $route ) { return '/publications/lookup' === $route; } ) ) );
api_expect( 'SEO provider discovery route is registered', true, in_array( '/seo/providers', $route_names, true ) );
api_expect( 'the publishing companion SEO capability route is registered', true, in_array( '/seo', $route_names, true ) );
api_expect( 'the publishing companion post SEO update route is registered', true, in_array( '/posts/(?P<post_id>\\d+)/seo', $route_names, true ) );
api_expect( 'per-post SEO routes are registered for read and write', 2, count( array_filter( $route_names, function ( $route ) { return false !== strpos( $route, '/seo/posts/' ); } ) ) );
api_expect( 'diagnostics route is registered', true, in_array( '/diagnostics', $route_names, true ) );

$GLOBALS['ld3_test_caps'] = array( 'edit_posts' => false, 'edit_pages' => false, 'edit_books' => true );
api_expect( 'users with only a custom post type capability may use discovery', true, $api->rest_content_permission() );
$GLOBALS['ld3_test_caps'] = array( 'edit_posts' => false, 'edit_pages' => false, 'edit_books' => false );
api_expect( 'users without any editable REST content type are denied discovery', false, $api->rest_content_permission() );
unset( $GLOBALS['ld3_test_caps'] );

$content_types = $api->rest_content_types();
api_expect( 'content discovery returns the native posts type', true, in_array( 'post', array_column( $content_types, 'slug' ), true ) );
api_expect( 'content discovery returns pages', true, in_array( 'page', array_column( $content_types, 'slug' ), true ) );
api_expect( 'content discovery returns REST-enabled custom types', true, in_array( 'book', array_column( $content_types, 'slug' ), true ) );
api_expect( 'custom content types retain their custom REST base', 'library', $content_types[2]['rest_base'] );
api_expect( 'content type discovery declares its supported editing features', true, in_array( 'editor', $content_types[0]['supports'], true ) );
api_expect( 'content type discovery exposes create/edit/publish/delete permissions', array( 'create' => true, 'edit' => true, 'edit_others' => true, 'publish' => true, 'delete' => true ), $content_types[0]['can'] );
api_expect( 'custom post type discovery exposes the connected user\'s edit permission', true, $content_types[2]['can']['edit'] );

$taxonomies = $api->rest_taxonomies();
api_expect( 'taxonomy discovery returns categories', true, in_array( 'category', array_column( $taxonomies, 'slug' ), true ) );
api_expect( 'taxonomy discovery returns custom taxonomies', true, in_array( 'book_genre', array_column( $taxonomies, 'slug' ), true ) );
api_expect( 'taxonomy discovery excludes taxonomies unrelated to editable content', false, in_array( 'private_tax', array_column( $taxonomies, 'slug' ), true ) );
$book_taxonomy = array_values( array_filter( $taxonomies, function ( $taxonomy ) { return 'book_genre' === $taxonomy['slug']; } ) )[0];
api_expect( 'taxonomy discovery reports real assign-terms permissions', true, $book_taxonomy['can']['assign_terms'] );
$GLOBALS['ld3_test_caps'] = array( 'edit_posts' => false, 'edit_pages' => false, 'edit_books' => true, 'manage_book_terms' => false );
$book_taxonomies = $api->rest_taxonomies();
$read_only_taxonomy = array_values( array_filter( $book_taxonomies, function ( $taxonomy ) { return 'book_readonly' === $taxonomy['slug']; } ) );
api_expect( 'taxonomy discovery keeps an editable content type\'s read-only taxonomy visible', 1, count( $read_only_taxonomy ) );
api_expect( 'custom taxonomy assignment is not inferred from edit_posts or edit_books', false, $read_only_taxonomy[0]['can']['assign_terms'] );
unset( $GLOBALS['ld3_test_caps'] );

$authors = $api->rest_authors();
api_expect( 'author discovery only returns other authors when the current user has edit-others permission', 2, count( $authors ) );
api_expect( 'author discovery identifies the current author', true, $authors[0]['is_current'] );
api_expect( 'current author can be assigned to the post types the user can edit', array( 'post', 'page' ), $authors[0]['assignable_for'] );
api_expect( 'other authors are scoped to the exact post types where edit-others is granted', array( 'post' ), $authors[1]['assignable_for'] );
api_expect( 'author discovery requires the authors-only filter', 'authors', $GLOBALS['ld3_get_users_calls'][0]['who'] );
$GLOBALS['ld3_test_caps'] = array( 'edit_others_posts' => false, 'edit_others_pages' => false, 'edit_others_books' => false );
$restricted_authors = $api->rest_authors();
api_expect( 'editors without edit-others permission may only assign themselves', array( 77 ), array_column( $restricted_authors, 'id' ) );
api_expect( 'the connected user remains assignable on owned content types', array( 'post', 'page' ), $restricted_authors[0]['assignable_for'] );
api_expect( 'author discovery does not enumerate users for a restricted editor', 1, count( $GLOBALS['ld3_get_users_calls'] ) );
unset( $GLOBALS['ld3_test_caps'] );

$capabilities = $api->rest_capabilities();
api_expect( 'capabilities report the connector version', '0.1.0', $capabilities['connector']['version'] );
api_expect( 'capabilities expose the configured REST URL', 'https://wordpress.example/wp-json/wp/v2/', $capabilities['wordpress']['rest_url'] );
api_expect( 'capabilities report media support from the real user permission', true, $capabilities['features']['media'] );
api_expect( 'capabilities include SEO provider discovery', true, is_array( $capabilities['seo_providers'] ) );
api_expect( 'capabilities include the LD3 publication read-back feature', true, $capabilities['features']['publication_readback'] );

class LD3_Test_Request {
	private $params;
	private $json;
	public function __construct( $params, $json = null ) { $this->params = $params; $this->json = $json; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
	public function get_json_params() { return $this->json; }
}

$GLOBALS['ld3_test_caps'] = array(
	'edit_others_posts' => false,
	'edit_others_pages' => false,
	'edit_others_books' => false,
);
$GLOBALS['ld3_query_log'] = array();
$GLOBALS['ld3_lookup_responses'] = array( array( 31 ) );
$GLOBALS['ld3_lookup_ids'] = array( 31 );
$lookup = $api->rest_publication_lookup( new LD3_Test_Request( array( 'package_id' => 'package_123' ) ) );
api_expect( 'publication lookup finds the matching package', true, $lookup['found'] );
api_expect( 'publication lookup constrains editors to their own posts when no post type grants edit-others access', 77, $GLOBALS['ld3_last_query']['author'] ?? null );
api_expect( 'publication lookup returns the matching WordPress post ID', 31, $lookup['post']['id'] );
api_expect( 'publication lookup limits each capability-scoped query to two possible duplicates', 2, $GLOBALS['ld3_last_query']['posts_per_page'] );

$GLOBALS['ld3_query_log'] = array();
$GLOBALS['ld3_lookup_responses'] = array( array(), array() );
$GLOBALS['ld3_test_caps']['edit_others_books'] = true;
$api->rest_publication_lookup( new LD3_Test_Request( array( 'package_id' => 'package_123' ) ) );
api_expect( 'publication lookup queries custom post types with their own edit-others permission', array( 'book' ), $GLOBALS['ld3_query_log'][0]['post_type'] );
api_expect( 'publication lookup still scopes post/page rows whose custom edit-others capability is absent', 77, $GLOBALS['ld3_query_log'][1]['author'] ?? null );
unset( $GLOBALS['ld3_test_caps'] );
api_expect( 'publication lookup returns the LD3 version identifier', 'version_456', $lookup['version_id'] );

$invalid_lookup = $api->rest_publication_lookup( new LD3_Test_Request( array( 'package_id' => 'bad value with spaces' ) ) );
api_expect( 'publication lookup rejects malformed package IDs', true, is_wp_error( $invalid_lookup ) );
api_expect( 'malformed package IDs have a stable error code', 'ld3_package_id_invalid', $invalid_lookup->get_error_code() );

$GLOBALS['ld3_query_log'] = array();
$GLOBALS['ld3_lookup_responses'] = array( array( 31, 32 ), array() );
$duplicate_lookup = $api->rest_publication_lookup( new LD3_Test_Request( array( 'package_id' => 'package_123' ) ) );
api_expect( 'publication lookup detects duplicate external posts', true, is_wp_error( $duplicate_lookup ) );
api_expect( 'duplicate publications return a conflict error', 'ld3_publication_duplicate', $duplicate_lookup->get_error_code() );

$GLOBALS['ld3_query_log'] = array();
$GLOBALS['ld3_lookup_responses'] = array( array(), array() );
$GLOBALS['ld3_query_log'] = array();
$GLOBALS['ld3_lookup_responses'] = array( array(), array() );
$GLOBALS['ld3_lookup_ids'] = array();
$not_found = $api->rest_publication_lookup( new LD3_Test_Request( array( 'package_id' => 'package_123' ) ) );
api_expect( 'publication lookup safely reports a missing package', false, $not_found['found'] );

$allowed_post = $api->rest_seo_post_permission( new LD3_Test_Request( array( 'post_id' => 31 ) ) );
$denied_post = $api->rest_seo_post_permission( new LD3_Test_Request( array( 'post_id' => 999 ) ) );
api_expect( 'SEO routes check edit capability for the exact post', true, $allowed_post );
api_expect( 'SEO routes refuse posts the connected user cannot edit', false, $denied_post );

// The publishing connector contract consumed by LD3 PR #55: capability discovery and
// one provider-verified update, without selecting a plugin when the site has a conflict.
$GLOBALS['ld3_active_plugins'] = array( 'wordpress-seo/wp-seo.php' );
$GLOBALS['ld3_test_caps'] = array( 'wpseo_edit_advanced_metadata' => true );
$GLOBALS['ld3_seo_meta'] = array();
$seo_capabilities = $api->rest_seo_capabilities();
api_expect( 'publishing SEO contract reports a reachable provider inventory', true, $seo_capabilities['ok'] );
api_expect( 'publishing SEO contract detects the single active Yoast provider', 'yoast', $seo_capabilities['plugin'] );
api_expect( 'publishing SEO contract permits the provider when the connected user has its capability', true, $seo_capabilities['available'] );
api_expect( 'publishing SEO contract exposes title as a supported field', true, $seo_capabilities['fields']['title'] ?? false );
api_expect( 'publishing SEO contract exposes description as a supported field', true, $seo_capabilities['fields']['description'] ?? false );

$seo_update = $api->rest_seo_update_meta(
	new LD3_Test_Request(
		array( 'post_id' => 31 ),
		array( 'title' => 'LD3 verified title', 'description' => 'LD3 verified description' )
	)
);
api_expect( 'publishing SEO contract writes through the selected provider', true, is_array( $seo_update ) );
api_expect( 'publishing SEO contract confirms verified read-back', true, $seo_update['verified'] ?? false );
api_expect( 'publishing SEO contract names the active provider', 'yoast', $seo_update['plugin'] ?? null );
api_expect( 'publishing SEO contract reports exactly the updated fields', array( 'title', 'description' ), $seo_update['fields'] ?? array() );
api_expect( 'publishing SEO contract returns the verified title', 'LD3 verified title', $seo_update['metadata']['title'] ?? null );
api_expect( 'publishing SEO contract returns the verified description', 'LD3 verified description', $seo_update['metadata']['description'] ?? null );

// Reject the entire patch before the first write if even one field is unsupported.
$partial_seo_update = $api->rest_seo_update_meta(
	new LD3_Test_Request(
		array( 'post_id' => 31 ),
		array( 'title' => 'Must not partially write', 'not_a_provider_field' => 'unsupported' )
	)
);
api_expect( 'publishing SEO contract rejects an unsupported field', true, is_wp_error( $partial_seo_update ) );
api_expect( 'publishing SEO contract returns a stable unsupported-field error', 'ld3_seo_fields_unsupported', $partial_seo_update->get_error_code() );
api_expect( 'publishing SEO contract does not partially write a supported field', 'LD3 verified title', WPSEO_Meta::get_value( 'title', 31 ) );

// Yoast's current Ability reads focus_keyphrase but does not accept it in update-post-seo-data.
$GLOBALS['ld3_yoast_abilities_enabled'] = true;
$modern_yoast_capabilities = $api->rest_seo_capabilities();
api_expect( 'current Yoast Ability advertises the title field', true, $modern_yoast_capabilities['fields']['title'] ?? false );
api_expect( 'current Yoast Ability does not advertise focus_keyword as writable', false, $modern_yoast_capabilities['fields']['focus_keyword'] ?? false );
$modern_yoast_focus_update = $api->rest_seo_update_meta(
	new LD3_Test_Request( array( 'post_id' => 31 ), array( 'focus_keyword' => 'not writable on the current Ability' ) )
);
api_expect( 'current Yoast Ability refuses a focus_keyword write', true, is_wp_error( $modern_yoast_focus_update ) );
api_expect( 'current Yoast Ability returns the unsupported-field error', 'ld3_seo_fields_unsupported', $modern_yoast_focus_update->get_error_code() );
api_expect( 'current Yoast Ability leaves existing title metadata untouched', 'LD3 verified title', WPSEO_Meta::get_value( 'title', 31 ) );
$GLOBALS['ld3_yoast_abilities_enabled'] = false;

// Multiple active plugins are never silently resolved to the first one.
$GLOBALS['ld3_active_plugins'] = array( 'wordpress-seo/wp-seo.php', 'wp-seopress/seopress.php' );
$seo_conflict = $api->rest_seo_capabilities();
api_expect( 'publishing SEO contract reports conflicting active providers', true, $seo_conflict['conflict'] );
api_expect( 'publishing SEO contract disables writes during a provider conflict', false, $seo_conflict['available'] );
api_expect( 'publishing SEO contract reports every conflicting provider', array( 'yoast', 'seopress' ), $seo_conflict['detected'] );
$conflicted_update = $api->rest_seo_update_meta(
	new LD3_Test_Request( array( 'post_id' => 31 ), array( 'title' => 'Must not choose a provider' ) )
);
api_expect( 'publishing SEO contract refuses writes during a provider conflict', true, is_wp_error( $conflicted_update ) );
api_expect( 'publishing SEO contract preserves the provider ambiguity code', 'ld3_seo_provider_ambiguous', $conflicted_update->get_error_code() );
api_expect( 'provider conflicts leave existing metadata untouched', 'LD3 verified title', WPSEO_Meta::get_value( 'title', 31 ) );

unset( $GLOBALS['ld3_active_plugins'], $GLOBALS['ld3_test_caps'] );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} WordPress API tests passed.\n";
