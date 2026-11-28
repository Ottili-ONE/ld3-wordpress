<?php
/**
 * Standalone contract tests for current Yoast abilities and the WordPress 6.0–6.8 fallback.
 * Run with: php tests/seo-yoast-ability.test.php
 */

define( 'ABSPATH', __DIR__ . '/../' );
define( 'WPSEO_VERSION', 'test' );

$GLOBALS['ld3_yoast_ability_available'] = true;
$GLOBALS['ld3_yoast_meta'] = array();
$GLOBALS['ld3_yoast_update_request'] = null;
$GLOBALS['ld3_yoast_read_request'] = null;
$GLOBALS['ld3_yoast_can_edit'] = true;

final class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
	private $route;
	private $params = array();
	public function __construct( $method, $route ) { $this->route = $route; }
	public function set_body_params( $params ) { $this->params = $params; }
	public function get_route() { return $this->route; }
	public function get_body_params() { return $this->params; }
}
class WP_REST_Response {
	private $status;
	private $data;
	public function __construct( $data = array(), $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_status() { return $this->status; }
	public function get_data() { return $this->data; }
}
class WPSEO_Meta {
	public static function set_value( $key, $value, $post_id ) { $GLOBALS['ld3_yoast_meta'][ $post_id ][ $key ] = $value; }
	public static function get_value( $key, $post_id ) { return $GLOBALS['ld3_yoast_meta'][ $post_id ][ $key ] ?? ''; }
}
function wp_get_ability( $name ) {
	return true === $GLOBALS['ld3_yoast_ability_available'] && in_array( $name, array( 'yoast-seo/update-post-seo-data', 'yoast-seo/get-post-seo-data' ), true ) ? new stdClass() : null;
}
function absint( $value ) { return abs( (int) $value ); }
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_post( $post_id ) { return 7 === (int) $post_id ? (object) array( 'ID' => 7, 'post_type' => 'post' ) : null; }
function current_user_can( $capability, $post_id = null ) {
	if ( 'edit_post' === $capability ) { return true === $GLOBALS['ld3_yoast_can_edit'] && 7 === (int) $post_id; }
	return true;
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function esc_url_raw( $value, $protocols = array() ) { return filter_var( $value, FILTER_VALIDATE_URL ) ? $value : ''; }
function wp_http_validate_url( $value ) { return false !== filter_var( $value, FILTER_VALIDATE_URL ); }
function rest_do_request( $request ) {
	$input = $request->get_body_params()['input'] ?? array();
	if ( '/wp-abilities/v1/abilities/yoast-seo/update-post-seo-data/run' === $request->get_route() ) {
		$GLOBALS['ld3_yoast_update_request'] = $request;
		if ( 7 !== (int) ( $input['post_id'] ?? 0 ) || ! current_user_can( 'edit_post', 7 ) ) {
			return new WP_REST_Response( array( 'code' => 'rest_forbidden' ), 403 );
		}
		$keys = array( 'seo_title' => 'title', 'meta_description' => 'metadesc', 'canonical' => 'canonical' );
		foreach ( $keys as $field => $key ) {
			if ( array_key_exists( $field, $input ) ) {
				WPSEO_Meta::set_value( $key, $input[ $field ], 7 );
			}
		}
		return new WP_REST_Response( array( 'post_id' => 7 ), 200 );
	}
	if ( '/wp-abilities/v1/abilities/yoast-seo/get-post-seo-data/run' === $request->get_route() ) {
		$GLOBALS['ld3_yoast_read_request'] = $request;
		if ( 7 !== (int) ( $input['post_id'] ?? 0 ) || ! current_user_can( 'edit_post', 7 ) ) {
			return new WP_REST_Response( array( 'code' => 'rest_forbidden' ), 403 );
		}
		return new WP_REST_Response( array( array(
			'post_id' => 7,
			'seo_title' => WPSEO_Meta::get_value( 'title', 7 ),
			'meta_description' => WPSEO_Meta::get_value( 'metadesc', 7 ),
			'focus_keyphrase' => WPSEO_Meta::get_value( 'focuskw', 7 ),
			'canonical' => WPSEO_Meta::get_value( 'canonical', 7 ),
		) ), 200 );
	}
	return new WP_REST_Response( array( 'code' => 'rest_no_route' ), 404 );
}
function seo_expect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

require __DIR__ . '/../includes/class-ld3-seo-adapter.php';
$adapter = new LD3_SEO_Adapter();
$modern_caps = $adapter->capabilities();
seo_expect( false, $modern_caps['fields']['focus_keyword'], 'The current Yoast ability does not claim support for focus keyphrase writes.' );
$input = array(
	'title' => 'Yoast SEO title',
	'description' => 'Yoast meta description',
	'focus_keyword' => 'Yoast focus phrase',
	'canonical_url' => 'https://example.test/article/',
);

$modern = $adapter->write( 7, $input );
seo_expect( false, is_wp_error( $modern ), 'The WordPress Abilities API path writes supported fields.' );
seo_expect( '/wp-abilities/v1/abilities/yoast-seo/update-post-seo-data/run', $GLOBALS['ld3_yoast_update_request']->get_route(), 'The current public Yoast ability endpoint is used.' );
$ability_input = $GLOBALS['ld3_yoast_update_request']->get_body_params()['input'];
seo_expect( 7, $ability_input['post_id'], 'The ability is pinned to the exact post ID.' );
seo_expect( 'Yoast SEO title', $ability_input['seo_title'], 'The normalized SEO title maps to the ability schema.' );
seo_expect( 'Yoast meta description', $ability_input['meta_description'], 'The normalized description maps to the ability schema.' );
seo_expect( 'https://example.test/article/', $ability_input['canonical'], 'The canonical URL maps to the ability schema.' );
seo_expect( true, $modern['verified'], 'Modern Yoast values are read back and verified.' );
seo_expect( '/wp-abilities/v1/abilities/yoast-seo/get-post-seo-data/run', $GLOBALS['ld3_yoast_read_request']->get_route(), "Persisted values are read through Yoast's documented read ability." );

$GLOBALS['ld3_yoast_ability_available'] = false;
$GLOBALS['ld3_yoast_update_request'] = null;
$GLOBALS['ld3_yoast_read_request'] = null;
$legacy_caps = $adapter->capabilities();
seo_expect( true, $legacy_caps['fields']['focus_keyword'], 'The legacy metadata API exposes the focus keyphrase field.' );
$legacy = $adapter->write( 7, array_merge( $input, array( 'focus_keyword' => 'Legacy Yoast phrase' ) ) );
seo_expect( false, is_wp_error( $legacy ), 'The legacy metadata API remains available without the Abilities API.' );
seo_expect( null, $GLOBALS['ld3_yoast_update_request'], 'The legacy WordPress path does not call an unavailable update ability.' );
seo_expect( null, $GLOBALS['ld3_yoast_read_request'], 'The legacy WordPress path does not call an unavailable read ability.' );
seo_expect( 'Yoast SEO title', WPSEO_Meta::get_value( 'title', 7 ), 'Legacy Yoast title is persisted.' );
seo_expect( 'Yoast meta description', WPSEO_Meta::get_value( 'metadesc', 7 ), 'Legacy Yoast description is persisted.' );
seo_expect( 'Legacy Yoast phrase', WPSEO_Meta::get_value( 'focuskw', 7 ), 'The legacy metadata API continues to support a focus keyphrase.' );

$GLOBALS['ld3_yoast_can_edit'] = false;
$denied = $adapter->write( 7, array( 'title' => 'Must be denied' ) );
seo_expect( true, is_wp_error( $denied ), 'Per-post permissions still apply.' );
seo_expect( 'ld3_seo_forbidden', $denied->get_error_code(), 'Permission failures use a stable error code.' );

echo "PASS: Yoast abilities and legacy adapter contract\n";
