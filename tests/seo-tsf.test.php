<?php
/** The SEO Framework data API contract test. Run with: php tests/seo-tsf.test.php */
define( 'ABSPATH', __DIR__ . '/../' );
$GLOBALS['ld3_tsf_meta'] = array();
$GLOBALS['ld3_tsf_post_api'] = null;

final class WP_Error {
	private $code; private $data;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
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
class LD3_TSF_Post_API {
	public function update_single_meta_item( $key, $value, $post_id ) { $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] = $value; }
	public function get_meta_item( $key, $post_id ) { return $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] ?? ''; }
}
class LD3_TSF_Plugin {
	private $post;
	public function __construct() { $this->post = new LD3_TSF_Post_API(); }
	public function post() { return $this->post; }
}
class LD3_TSF_Data {
	private $plugin;
	public function __construct() { $this->plugin = new class() { public function post() { return $GLOBALS['ld3_tsf_post_api']; } }; }
	public function plugin() { return $this->plugin; }
}
class LD3_TSF_App {
	private $data;
	public function __construct() { $this->data = new LD3_TSF_Data(); }
	public function data() { return $this->data; }
}
function tsf() {
	static $app = null;
	if ( null === $app ) {
		$GLOBALS['ld3_tsf_post_api'] = new LD3_TSF_Post_API();
		$app = new LD3_TSF_App();
	}
	return $app;
}
function seo_expect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}
require __DIR__ . '/../includes/class-ld3-seo-adapter.php';
$adapter = new LD3_SEO_Adapter();
$caps = $adapter->capabilities();
seo_expect( 'the_seo_framework', $caps['plugin'], 'The SEO Framework is detected.' );
seo_expect( false, $caps['fields']['focus_keyword'], 'TSF does not claim unsupported focus-keyword support.' );
$answer = $adapter->write( 7, array(
	'title' => 'TSF title',
	'description' => 'TSF description',
	'canonical_url' => 'https://example.test/article/',
) );
seo_expect( false, is_wp_error( $answer ), 'The TSF post metadata API accepts the normalized fields.' );
seo_expect( true, $answer['verified'], 'TSF fields are read back and verified.' );
seo_expect( 'TSF title', tsf()->data()->plugin()->post()->get_meta_item( 'doctitle', 7 ), 'TSF title is saved with the doctitle key.' );
seo_expect( 'TSF description', tsf()->data()->plugin()->post()->get_meta_item( 'description', 7 ), 'TSF description is saved.' );
seo_expect( 'https://example.test/article/', tsf()->data()->plugin()->post()->get_meta_item( 'canonical', 7 ), 'TSF canonical URL is saved.' );

class LD3_TSF_Legacy_Post_API {
	public function update_single_post_meta_item( $key, $value, $post_id ) { $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] = $value; }
	public function get_post_meta_item( $key, $post_id ) { return $GLOBALS['ld3_tsf_meta'][ $post_id ][ $key ] ?? ''; }
}
$GLOBALS['ld3_tsf_post_api'] = new LD3_TSF_Legacy_Post_API();
$legacy = $adapter->write( 7, array( 'title' => 'TSF legacy title', 'description' => 'TSF legacy description' ) );
seo_expect( false, is_wp_error( $legacy ), 'The older public TSF post meta API remains supported.' );
seo_expect( true, $legacy['verified'], 'Legacy TSF values are read back and verified.' );
seo_expect( 'TSF legacy title', tsf()->data()->plugin()->post()->get_post_meta_item( 'doctitle', 7 ), 'The older public TSF title method is used.' );
echo "PASS: The SEO Framework current and legacy post data API contract\n";
