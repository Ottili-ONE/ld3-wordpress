<?php
/** SEOPress REST route contract test. Run with: php tests/seo-seopress.test.php */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'SEOPRESS_VERSION', 'test' );
$GLOBALS['ld3_seopress_meta'] = array();
$GLOBALS['ld3_seopress_routes'] = array();

final class WP_Error {
	private $code; private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
	private $method; private $route; private $params = array();
	public function __construct( $method, $route ) { $this->method = $method; $this->route = $route; }
	public function set_body_params( $params ) { $this->params = $params; }
	public function get_method() { return $this->method; }
	public function get_route() { return $this->route; }
	public function get_body_params() { return $this->params; }
}
class WP_REST_Response {
	private $status;
	public function __construct( $data = array(), $status = 200 ) { $this->status = $status; }
	public function get_status() { return $this->status; }
}
function absint( $value ) { return abs( (int) $value ); }
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_post( $id ) { return 7 === (int) $id ? (object) array( 'ID' => 7, 'post_type' => 'post' ) : null; }
function current_user_can( $capability, $post_id = null ) { return 'edit_post' !== $capability || 7 === (int) $post_id; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function esc_url_raw( $value, $protocols = array() ) { return filter_var( $value, FILTER_VALIDATE_URL ) ? $value : ''; }
function wp_http_validate_url( $value ) { return false !== filter_var( $value, FILTER_VALIDATE_URL ); }
function update_post_meta( $post_id, $key, $value ) { $GLOBALS['ld3_seopress_meta'][ $post_id ][ $key ] = $value; }
function get_post_meta( $post_id, $key, $single = false ) { return $GLOBALS['ld3_seopress_meta'][ $post_id ][ $key ] ?? ''; }
function rest_do_request( $request ) {
	$route = $request->get_route();
	$GLOBALS['ld3_seopress_routes'][] = array( 'method' => $request->get_method(), 'route' => $route, 'body' => $request->get_body_params() );
	$body = $request->get_body_params();
	if ( '/seopress/v1/posts/7/title-description-metas' === $route ) {
		update_post_meta( 7, '_seopress_titles_title', $body['title'] ?? '' );
		update_post_meta( 7, '_seopress_titles_desc', $body['description'] ?? '' );
		return new WP_REST_Response( array( 'code' => 'success' ), 200 );
	}
	if ( '/seopress/v1/posts/7/target-keywords' === $route ) {
		update_post_meta( 7, '_seopress_analysis_target_kw', $body['_seopress_analysis_target_kw'] ?? '' );
		return new WP_REST_Response( array( 'code' => 'success' ), 200 );
	}
	if ( '/seopress/v1/posts/7/meta-robot-settings' === $route ) {
		update_post_meta( 7, '_seopress_robots_canonical', $body['_seopress_robots_canonical'] ?? '' );
		return new WP_REST_Response( array( 'code' => 'success' ), 200 );
	}
	return new WP_REST_Response( array(), 404 );
}
function seo_expect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}
require __DIR__ . '/../includes/class-ld3-seo-adapter.php';
$adapter = new LD3_SEO_Adapter();
$answer = $adapter->write( 7, array(
	'title' => 'SEOPress title',
	'description' => 'SEOPress description',
	'focus_keyword' => 'SEOPress keyword',
	'canonical_url' => 'https://example.test/article/',
) );
seo_expect( false, is_wp_error( $answer ), 'SEOPress accepts the documented metadata routes.' );
seo_expect( true, $answer['verified'], 'All SEOPress values are read back and verified.' );
seo_expect( 'SEOPress title', get_post_meta( 7, '_seopress_titles_title', true ), 'Title is saved.' );
seo_expect( 'SEOPress description', get_post_meta( 7, '_seopress_titles_desc', true ), 'Description is saved.' );
seo_expect( 'SEOPress keyword', get_post_meta( 7, '_seopress_analysis_target_kw', true ), 'Target keyword is saved.' );
seo_expect( 'https://example.test/article/', get_post_meta( 7, '_seopress_robots_canonical', true ), 'Canonical URL is saved.' );
seo_expect( 3, count( $GLOBALS['ld3_seopress_routes'] ), 'Three dedicated SEOPress REST routes are called.' );
seo_expect( 'PUT', $GLOBALS['ld3_seopress_routes'][0]['method'], 'SEOPress write requests use PUT.' );
seo_expect( '/seopress/v1/posts/7/title-description-metas', $GLOBALS['ld3_seopress_routes'][0]['route'], 'Title and description use the official route.' );
seo_expect( '/seopress/v1/posts/7/target-keywords', $GLOBALS['ld3_seopress_routes'][1]['route'], 'Keywords use the official route.' );
seo_expect( '/seopress/v1/posts/7/meta-robot-settings', $GLOBALS['ld3_seopress_routes'][2]['route'], 'Canonical URL uses the official route.' );
echo "PASS: SEOPress REST adapter contract\n";
