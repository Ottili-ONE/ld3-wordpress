<?php
/**
 * Standalone contract tests for the plugin-aware SEO adapter.
 * Run with: php tests/seo-adapter.test.php
 */

define( 'ABSPATH', __DIR__ . '/../' );
define( 'RANK_MATH_VERSION', 'test' );

final class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

$GLOBALS['ld3_seo_meta'] = array();
$GLOBALS['ld3_seo_can_edit'] = true;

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
	public function __construct( $data = array(), $status = 200 ) { $this->status = $status; }
	public function get_status() { return $this->status; }
	public function get_data() { return array(); }
}

function rest_do_request( $request ) {
	if ( '/rankmath/v1/updateMeta' !== $request->get_route() ) {
		return new WP_REST_Response( array(), 404 );
	}
	$params = $request->get_body_params();
	if ( 'post' !== $params['objectType'] || ! current_user_can( 'edit_post', $params['objectID'] ) ) {
		return new WP_REST_Response( array(), 403 );
	}
	foreach ( $params['meta'] as $key => $value ) {
		update_post_meta( $params['objectID'], $key, $value );
	}
	return new WP_REST_Response( array(), 200 );
}

function absint( $value ) { return abs( (int) $value ); }
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_post( $post_id ) { return 7 === (int) $post_id ? (object) array( 'ID' => 7, 'post_type' => 'post' ) : null; }
function current_user_can( $capability, $post_id = null ) {
	if ( 'edit_post' === $capability ) { return true === $GLOBALS['ld3_seo_can_edit'] && 7 === (int) $post_id; }
	return true;
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['ld3_seo_meta'][ (int) $post_id ][ $key ] = $value;
	return true;
}
function get_post_meta( $post_id, $key, $single = false ) {
	return $GLOBALS['ld3_seo_meta'][ (int) $post_id ][ $key ] ?? '';
}

require __DIR__ . '/../includes/class-ld3-seo-adapter.php';

function seo_expect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}
Expected: " . var_export( $expected, true ) . "
Actual: " . var_export( $actual, true ) . "
" );
		exit( 1 );
	}
}

$adapter = new LD3_SEO_Adapter();
$caps = $adapter->capabilities();
seo_expect( true, $caps['available'], 'Rank Math is detected.' );
seo_expect( 'rank_math', $caps['plugin'], 'The selected adapter is Rank Math.' );
seo_expect( true, $caps['fields']['focus_keyword'], 'Rank Math exposes its focus keyword field.' );

$written = $adapter->write(
	7,
	array(
		'title'         => 'LD3 SEO title',
		'description'   => 'A persisted meta description.',
		'focus_keyword' => 'LD3 connector',
	)
);
seo_expect( true, ! is_wp_error( $written ), 'The Rank Math adapter accepts an editable post.' );
seo_expect( true, $written['verified'], 'The adapter reports verified metadata only after read-back.' );
seo_expect( 'LD3 SEO title', get_post_meta( 7, 'rank_math_title', true ), 'The SEO title is persisted to Rank Math metadata.' );
seo_expect( 'A persisted meta description.', get_post_meta( 7, 'rank_math_description', true ), 'The description is persisted to Rank Math metadata.' );
seo_expect( 'LD3 connector', get_post_meta( 7, 'rank_math_focus_keyword', true ), 'The focus keyword is persisted to Rank Math metadata.' );

$GLOBALS['ld3_seo_can_edit'] = false;
$denied = $adapter->write( 7, array( 'title' => 'Must be denied' ) );
seo_expect( true, is_wp_error( $denied ), 'A user without per-post permission is rejected.' );
seo_expect( 'ld3_seo_forbidden', $denied->get_error_code(), 'Permission failures use a stable error code.' );

if ( true ) { class WPSEO_Meta {} }
$conflict = $adapter->capabilities();
seo_expect( false, $conflict['available'], 'A second active SEO plugin disables ambiguous writes.' );
seo_expect( true, $conflict['conflict'], 'Plugin conflicts are reported explicitly.' );
seo_expect( array( 'rank_math', 'yoast' ), $conflict['detected'], 'The conflicting plugins are named.' );

echo "PASS: SEO adapter contract (Rank Math, per-post permissions, conflict detection)
";
