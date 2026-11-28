<?php
/** Standalone SiteOrigin publishing tests; no WordPress installation is required. */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'LD3_CONNECTOR_VERSION', '0.2.0' );

$GLOBALS['ld3_so_posts'] = array();
$GLOBALS['ld3_so_meta'] = array();
$GLOBALS['ld3_so_next'] = 100;
$GLOBALS['ld3_so_routes'] = array();
$GLOBALS['ld3_so_caps'] = array( 'edit_posts' => true, 'publish_posts' => true, 'assign_terms' => true, 'upload_files' => true );
$GLOBALS['ld3_so_terms'] = array();
$GLOBALS['ld3_so_preview_rendered'] = false;

function __( $message, $domain = '' ) { return $message; }
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function register_rest_route( $namespace, $route, $args ) { $GLOBALS['ld3_so_routes'][] = array( $namespace, $route, $args ); }
function rest_ensure_response( $value ) { return $value; }
function current_user_can( $capability, $object_id = null ) {
	if ( 'edit_post' === $capability ) {
		return ( isset( $GLOBALS['ld3_so_posts'][ (int) $object_id ] ) || 90 === (int) $object_id ) && ! empty( $GLOBALS['ld3_so_caps']['edit_posts'] );
	}
	return ! empty( $GLOBALS['ld3_so_caps'][ $capability ] );
}
function get_taxonomy( $name ) { return in_array( $name, array( 'category', 'post_tag' ), true ) ? (object) array( 'cap' => (object) array( 'assign_terms' => 'assign_terms' ) ) : null; }
function get_current_user_id() { return 77; }
function get_post( $id ) {
	if ( 90 === (int) $id ) return (object) array( 'ID' => 90, 'post_type' => 'attachment', 'post_status' => 'inherit' );
	return $GLOBALS['ld3_so_posts'][ (int) $id ] ?? null;
}
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['ld3_so_meta'][ (int) $id ][ $key ] ?? ''; }
function get_posts( $args = array() ) {
	$matches = array();
	foreach ( $GLOBALS['ld3_so_meta'] as $id => $meta ) {
		if ( isset( $meta[ $args['meta_key'] ?? '' ] ) && $meta[ $args['meta_key'] ] === ( $args['meta_value'] ?? null ) && isset( $GLOBALS['ld3_so_posts'][ $id ] ) ) $matches[] = $GLOBALS['ld3_so_posts'][ $id ];
	}
	return array_slice( $matches, 0, (int) ( $args['numberposts'] ?? 5 ) );
}
function update_post_meta( $id, $key, $value ) { $GLOBALS['ld3_so_meta'][ (int) $id ][ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['ld3_so_meta'][ (int) $id ][ $key ] ); return true; }
function wp_kses_post( $value ) { return strip_tags( (string) $value, '<p><div><span><strong><em><a><table><thead><tbody><tr><th><td><ul><ol><li><h1><h2><h3><blockquote><br><hr>' ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\\-]/', '', (string) $value ) ); }
function sanitize_title( $value ) { return strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '-', (string) $value ), '-' ) ); }
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_slash( $value ) { return $value; }
function wp_generate_uuid4() { static $n = 0; ++$n; return sprintf( '00000000-0000-4000-8000-%012d', $n ); }
function wp_insert_post( $fields, $wp_error = false ) {
	$id = $GLOBALS['ld3_so_next']++;
	$fields['ID'] = $id;
	$fields['post_name'] = $fields['post_name'] ?? 'post-' . $id;
	$fields['post_excerpt'] = $fields['post_excerpt'] ?? '';
	$fields['post_content'] = $fields['post_content'] ?? '';
	$fields['post_modified_gmt'] = '2026-11-28 22:00:00';
	$GLOBALS['ld3_so_posts'][ $id ] = (object) $fields;
	return $id;
}
function wp_update_post( $fields, $wp_error = false ) {
	$id = (int) ( $fields['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['ld3_so_posts'][ $id ] ) ) return new WP_Error( 'missing', 'Missing post', array( 'status' => 404 ) );
	foreach ( $fields as $key => $value ) {
		if ( 'ID' !== $key ) $GLOBALS['ld3_so_posts'][ $id ]->$key = $value;
	}
	$GLOBALS['ld3_so_posts'][ $id ]->post_modified_gmt = '2026-11-28 22:01:00';
	return $id;
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['ld3_so_posts'][ (int) $id ], $GLOBALS['ld3_so_meta'][ (int) $id ] ); }
function get_permalink( $id ) { return 'https://example.test/?p=' . (int) $id; }
function wp_set_post_categories( $id, $terms, $append = false ) { $GLOBALS['ld3_so_terms'][ $id ]['categories'] = $terms; return $terms; }
function wp_set_post_terms( $id, $terms, $taxonomy = 'post_tag', $append = false ) { $GLOBALS['ld3_so_terms'][ $id ][ $taxonomy ] = $terms; return $terms; }
function set_post_thumbnail( $id, $media ) { $GLOBALS['ld3_so_posts'][ $id ]->featured_media = $media; return true; }
function delete_post_thumbnail( $id ) { unset( $GLOBALS['ld3_so_posts'][ $id ]->featured_media ); return true; }
function wp_get_post_categories( $id, $args = array() ) { return $GLOBALS['ld3_so_terms'][ $id ]['categories'] ?? array(); }
function wp_get_post_tags( $id, $args = array() ) { return $GLOBALS['ld3_so_terms'][ $id ]['post_tag'] ?? array(); }
function get_post_thumbnail_id( $id ) { return $GLOBALS['ld3_so_posts'][ $id ]->featured_media ?? 0; }
function siteorigin_panels_setting( $key = null ) { return false; }
function esc_url( $value ) { return $value; }

class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; }
class WP_Error {
	private $code; private $message; private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Response {
	private $data; private $status;
	public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
}
class WP_REST_Request {
	private $params;
	public function __construct( $params = array() ) { $this->params = $params; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}
class SiteOrigin_Widget_Editor_Widget {}
class LD3_Test_SiteOrigin_Renderer {
	public function render( $post_id, $enqueue_css, $panels_data, &$layout_data = array(), $is_preview = false ) {
		$GLOBALS['ld3_so_preview_rendered'] = (bool) $is_preview;
		$layout_data = array( 'rendered' => true );
		$html = '<div class="panel-layout">';
		foreach ( $panels_data['widgets'] as $widget ) {
			$info = $widget['panels_info'] ?? array();
			$class = $info['class'] ?? '';
			if ( 'SiteOrigin_Widget_Editor_Widget' === $class ) $html .= (string) ( $widget['text'] ?? '' );
			if ( 'WP_Widget_Custom_HTML' === $class ) $html .= (string) ( $widget['content'] ?? '' );
		}
		$html .= '</div>';
		return $is_preview ? $html . '<style class="panels-style">.panel-layout{display:block}</style>' : $html;
	}
}
class SiteOrigin_Panels {
	public static function renderer() { return new LD3_Test_SiteOrigin_Renderer(); }
}
require __DIR__ . '/../includes/class-ld3-siteorigin-integration.php';

$tests = 0;
$failures = array();
function so_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

$api = new LD3_SiteOrigin_Integration();
$api->register_rest_routes();
$routes = array_column( $GLOBALS['ld3_so_routes'], 1 );
so_expect( 'SiteOrigin status route is registered', true, in_array( '/siteorigin', $routes, true ) );
so_expect( 'SiteOrigin create route is registered', true, in_array( '/siteorigin/posts', $routes, true ) );
so_expect( 'SiteOrigin update route is registered', true, in_array( '/siteorigin/posts/(?P<post_id>[0-9]+)', $routes, true ) );
so_expect( 'SiteOrigin marker lookup route is registered', true, in_array( '/siteorigin/lookup', $routes, true ) );
so_expect( 'SiteOrigin status reports available when both plugins are loaded', true, $api->rest_status()['available'] );

$created = $api->rest_create_post( new WP_REST_Request( array(
	'title' => 'First article', 'slug' => 'first-article', 'excerpt' => 'Summary',
	'content' => '<p>Initial article body.</p>', 'marker' => 'ld3:create-1', 'status' => 'draft',
	'categories' => array( 7 ), 'tags' => array( 8 ), 'featured_media' => 90,
) ) );
so_expect( 'create returns HTTP 201', 201, $created->get_status() );
$created_data = $created->get_data();
$post_id = $created_data['id'];
$layout = get_post_meta( $post_id, 'panels_data', true );
so_expect( 'create produces one SiteOrigin grid', 1, count( $layout['grids'] ) );
so_expect( 'create produces one grid cell', 1, count( $layout['grid_cells'] ) );
so_expect( 'create produces the editor widget', 'SiteOrigin_Widget_Editor_Widget', $layout['widgets'][0]['panels_info']['class'] );
so_expect( 'create has a unique widget UUID', true, (bool) preg_match( '/^[0-9a-f-]{36}$/', $layout['widgets'][0]['panels_info']['widget_id'] ) );
so_expect( 'create has the SiteOrigin form ID', 32, strlen( $layout['widgets'][0]['_sow_form_id'] ) );
so_expect( 'create stores the content in the editor widget', true, false !== strpos( $layout['widgets'][0]['text'], 'Initial article body.' ) );
so_expect( 'create stores the LD3 marker in the editor widget', true, false !== strpos( $layout['widgets'][0]['text'], '<!-- ld3:create-1 -->' ) );
so_expect( 'create stores a private delivery marker outside post_content', 'ld3:create-1', get_post_meta( $post_id, '_ld3_siteorigin_delivery_marker', true ) );
$found_marker = $api->rest_lookup_post( new WP_REST_Request( array( 'marker' => 'ld3:create-1' ) ) );
so_expect( 'private marker lookup finds the exact created post', $post_id, $found_marker['post']['id'] );
$invalid_marker = $api->rest_lookup_post( new WP_REST_Request( array( 'marker' => 'not-a-delivery-marker' ) ) );
so_expect( 'private marker lookup refuses malformed markers', true, is_wp_error( $invalid_marker ) );
$duplicate_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Duplicate marker fixture' ), true );
update_post_meta( $duplicate_id, '_ld3_siteorigin_delivery_marker', 'ld3:create-1' );
$duplicate_marker = $api->rest_lookup_post( new WP_REST_Request( array( 'marker' => 'ld3:create-1' ) ) );
so_expect( 'private marker lookup reports duplicate markers as a conflict', 'ld3_siteorigin_marker_conflict', $duplicate_marker->get_error_code() );
delete_post_meta( $duplicate_id, '_ld3_siteorigin_delivery_marker' );
wp_delete_post( $duplicate_id, true );
so_expect( 'create stores rendered SiteOrigin HTML in post_content', true, false !== strpos( $created_data['content']['raw'], 'Initial article body.' ) );
so_expect( "fallback rendering uses SiteOrigin preview stylesheet output", true, $GLOBALS['ld3_so_preview_rendered'] );
so_expect( "fallback includes SiteOrigin rendered layout stylesheet", true, false !== strpos( $created_data['content']['raw'], 'class="panels-style"' ) );
so_expect( 'create keeps the LD3 marker in post_content fallback', true, false !== strpos( $created_data['content']['raw'], '<!-- ld3:create-1 -->' ) );
so_expect( 'create preserves category, tag and featured media fields', array( 7 ), $GLOBALS['ld3_so_terms'][ $post_id ]['categories'] );
so_expect( 'create stores the featured image', 90, get_post_thumbnail_id( $post_id ) );

$custom_html = array(
	'content' => '<table><tbody><tr><td>Keep me</td></tr></tbody></table>',
	'title' => 'Results',
	'panels_info' => array( 'class' => 'WP_Widget_Custom_HTML', 'grid' => 0, 'cell' => 0, 'id' => 1, 'widget_id' => 'custom-widget-uuid', 'style' => array( 'margin' => '10px' ) ),
);
$existing = get_post_meta( $post_id, 'panels_data', true );
$existing['widgets'][] = $custom_html;
update_post_meta( $post_id, 'panels_data', $existing );

$updated = $api->rest_update_post( new WP_REST_Request( array(
	'post_id' => $post_id, 'title' => 'Updated article', 'slug' => 'updated-article', 'excerpt' => 'Updated summary',
	'content' => '<p>Revised article body.</p>', 'marker' => 'ld3:update-2', 'status' => 'draft',
	'categories' => array( 7 ), 'tags' => array( 8 ), 'featured_media' => 90,
) ) );
so_expect( 'update returns HTTP 200', 200, $updated->get_status() );
$updated_layout = get_post_meta( $post_id, 'panels_data', true );
so_expect( 'update changes the editor widget text', true, false !== strpos( $updated_layout['widgets'][0]['text'], 'Revised article body.' ) );
so_expect( 'update changes the editor widget marker', true, false !== strpos( $updated_layout['widgets'][0]['text'], '<!-- ld3:update-2 -->' ) );
so_expect( 'update refreshes the private delivery marker', 'ld3:update-2', get_post_meta( $post_id, '_ld3_siteorigin_delivery_marker', true ) );
so_expect( 'old private marker no longer resolves after a successful update', false, $api->rest_lookup_post( new WP_REST_Request( array( 'marker' => 'ld3:create-1' ) ) )['found'] );
so_expect( 'update preserves the Custom HTML widget exactly', $custom_html, $updated_layout['widgets'][1] );
so_expect( 'update renders the retained Custom HTML widget into the fallback', true, false !== strpos( $updated->get_data()['content']['raw'], 'Keep me' ) );
so_expect( 'update refreshes the fallback article text', true, false !== strpos( $updated->get_data()['content']['raw'], 'Revised article body.' ) );

// A post without SiteOrigin data is converted without losing the new article content.
$plain_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Plain', 'post_content' => '<p>old body</p>' ), true );
$converted = $api->rest_update_post( new WP_REST_Request( array(
	'post_id' => $plain_id, 'title' => 'Converted', 'content' => '<p>Converted body.</p>', 'marker' => 'ld3:convert-3', 'status' => 'draft',
) ) );
so_expect( 'standard post without panels_data converts successfully', 200, $converted->get_status() );
so_expect( 'converted post gets a SiteOrigin Editor widget', 'SiteOrigin_Widget_Editor_Widget', get_post_meta( $plain_id, 'panels_data', true )['widgets'][0]['panels_info']['class'] );
so_expect( 'converted post gets rendered fallback HTML', true, false !== strpos( $converted->get_data()['content']['raw'], 'Converted body.' ) );

$editor_text_before_denied_update = $updated_layout['widgets'][0]['text'];
$GLOBALS['ld3_so_caps']['assign_terms'] = false;
$denied_update_terms = $api->rest_update_post( new WP_REST_Request( array(
	'post_id' => $post_id, 'title' => 'Must stay unchanged', 'content' => '<p>Must not replace the article.</p>', 'status' => 'draft', 'categories' => array( 99 ),
) ) );
so_expect( 'a user without the taxonomy assign capability cannot update assigned categories', true, is_wp_error( $denied_update_terms ) );
so_expect( 'a taxonomy capability refusal leaves the editor widget unchanged', $editor_text_before_denied_update, get_post_meta( $post_id, 'panels_data', true )['widgets'][0]['text'] );
$GLOBALS['ld3_so_caps']['assign_terms'] = true;
$posts_before_denied_terms = count( $GLOBALS['ld3_so_posts'] );
$GLOBALS['ld3_so_caps']['assign_terms'] = false;
$denied_terms = $api->rest_create_post( new WP_REST_Request( array(
	'title' => 'Forbidden terms', 'content' => '<p>Forbidden</p>', 'status' => 'draft', 'categories' => array( 7 ),
) ) );
so_expect( 'a user without the taxonomy assign capability cannot assign a category', true, is_wp_error( $denied_terms ) );
so_expect( 'a taxonomy capability refusal creates no partial post', $posts_before_denied_terms, count( $GLOBALS['ld3_so_posts'] ) );
$GLOBALS['ld3_so_caps']['assign_terms'] = true;
$GLOBALS['ld3_so_caps']['publish_posts'] = false;
so_expect(
	'a user without publish capability cannot create a published SiteOrigin post',
	false,
	$api->rest_create_permission( new WP_REST_Request( array( 'status' => 'publish' ) ) )
);
so_expect(
	'a user without publish capability cannot update a post to published',
	true,
	is_wp_error(
		$api->rest_update_post(
			new WP_REST_Request( array( 'post_id' => $post_id, 'title' => 'x', 'content' => '<p>x</p>', 'status' => 'publish' ) )
		)
	)
);

echo "\n{$tests} tests; " . count( $failures ) . " failures\n";
if ( $failures ) {
	foreach ( $failures as $failure ) echo $failure . "\n";
	exit( 1 );
}
