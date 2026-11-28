<?php
/** AIOSEO REST field contract test. Run with: php tests/seo-aioseo.test.php */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'AIOSEO_VERSION', 'test' );
$GLOBALS['ld3_aioseo_meta'] = array();
$GLOBALS['ld3_aioseo_capability'] = true;

final class WP_Error {
	private $code; private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
	private $method; private $route; private $params = array();
	public function __construct( $method, $route ) { $this->method = $method; $this->route = $route; }
	public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
	public function set_body_params( $params ) { $this->params = array_merge( $this->params, $params ); }
	public function get_method() { return $this->method; }
	public function get_route() { return $this->route; }
	public function get_body_params() { return $this->params; }
}
class WP_REST_Response {
	private $status; private $data;
	public function __construct( $data = array(), $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_status() { return $this->status; }
	public function get_data() { return $this->data; }
}
function absint( $value ) { return abs( (int) $value ); }
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_post( $id ) { return 7 === (int) $id ? (object) array( 'ID' => 7, 'post_type' => 'post' ) : null; }
function get_post_type_object( $type ) { return 'post' === $type ? (object) array( 'rest_base' => 'posts' ) : null; }
function current_user_can( $capability, $post_id = null ) {
	if ( 'edit_post' === $capability ) return 7 === (int) $post_id;
	if ( 'aioseo_page_general_settings' === $capability ) return true === $GLOBALS['ld3_aioseo_capability'];
	return true;
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function rest_do_request( $request ) {
	if ( '/wp/v2/posts/7' !== $request->get_route() ) return new WP_REST_Response( array(), 404 );
	if ( 'GET' === $request->get_method() ) return new WP_REST_Response( array( 'aioseo_meta_data' => (object) ( $GLOBALS['ld3_aioseo_meta'][7] ?? array() ) ) );
	if ( ! current_user_can( 'aioseo_page_general_settings' ) ) return new WP_REST_Response( array( 'code' => 'rest_forbidden' ), 403 );
	$body = $request->get_body_params();
	$GLOBALS['ld3_aioseo_meta'][7] = array_merge( $GLOBALS['ld3_aioseo_meta'][7] ?? array(), $body['aioseo_meta_data'] ?? array() );
	return new WP_REST_Response( array( 'aioseo_meta_data' => $GLOBALS['ld3_aioseo_meta'][7] ), 200 );
}
function aioseo() { return true; }
function seo_expect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}
require __DIR__ . '/../includes/class-ld3-seo-adapter.php';
$adapter = new LD3_SEO_Adapter();
$caps = $adapter->capabilities();
seo_expect( 'aioseo', $caps['plugin'], 'AIOSEO is detected.' );
seo_expect( true, $caps['fields']['title'], 'AIOSEO supports the SEO title.' );
seo_expect( true, $caps['fields']['description'], 'AIOSEO supports the meta description.' );
seo_expect( false, $caps['fields']['focus_keyword'], 'Unsupported AIOSEO focus-keyword mapping is not advertised.' );
$answer = $adapter->write( 7, array( 'title' => 'AIOSEO title', 'description' => 'AIOSEO description' ) );
seo_expect( false, is_wp_error( $answer ), 'AIOSEO accepts its documented REST meta field.' );
seo_expect( true, $answer['verified'], 'AIOSEO values are read back from the WordPress REST field.' );
seo_expect( 'AIOSEO title', $GLOBALS['ld3_aioseo_meta'][7]['title'], 'The title is persisted in AIOSEO data.' );
seo_expect( 'AIOSEO description', $GLOBALS['ld3_aioseo_meta'][7]['description'], 'The description is persisted in AIOSEO data.' );
$GLOBALS['ld3_aioseo_capability'] = false;
$denied = $adapter->write( 7, array( 'title' => 'Must be denied' ) );
seo_expect( true, is_wp_error( $denied ), 'AIOSEO capability checks are preserved.' );
seo_expect( 'ld3_seo_plugin_rejected', $denied->get_error_code(), 'AIOSEO permission errors stay visible to LD3.' );
echo "PASS: AIOSEO REST adapter contract\n";
