<?php
/** Standalone tests for the one-time LD3 connect token exchange. */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['ld3_connect_options'] = array();
$GLOBALS['ld3_connect_transients'] = array();

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function __( $message, $domain = '' ) { return $message; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ld3_connect_options'] )
		? $GLOBALS['ld3_connect_options'][ $key ]
		: $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['ld3_connect_options'][ $key ] = $value;
	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $key, $GLOBALS['ld3_connect_options'] ) ) {
		return false;
	}
	$GLOBALS['ld3_connect_options'][ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['ld3_connect_options'][ $key ] );
	return true;
}
function get_transient( $key ) {
	return $GLOBALS['ld3_connect_transients'][ $key ] ?? false;
}
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['ld3_connect_transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['ld3_connect_transients'][ $key ] );
	return true;
}
function get_userdata( $user_id ) {
	return 77 === (int) $user_id ? (object) array( 'ID' => 77 ) : false;
}
function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
	return str_repeat( 'T', (int) $length );
}
function wp_hash_password( $password ) { return 'password-hash:' . $password; }
function rest_ensure_response( $value ) { return $value; }
function get_site_url() { return 'https://wordpress.example'; }

class WP_Error {
	private $code;
	public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }

class LD3_Connect_Test_Request {
	private $params;
	public function __construct( $params ) { $this->params = $params; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}

require __DIR__ . '/../includes/class-ld3-seo-integration.php';
require __DIR__ . '/../includes/class-ld3-wordpress-api.php';
require __DIR__ . '/../includes/class-ld3-connector.php';

$connector = ( new ReflectionClass( 'LD3_Connector' ) )->newInstanceWithoutConstructor();
$method = new ReflectionMethod( 'LD3_Connector', 'rest_token' );
$method->setAccessible( true );
$tests = 0;
$failures = array();

function connect_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

function connect_reset() {
	$GLOBALS['ld3_connect_options'] = array();
	$GLOBALS['ld3_connect_transients'] = array();
}

$state = str_repeat( 'A', 32 );
connect_reset();
$GLOBALS['ld3_connect_transients'][ 'ld3_connector_pending_' . $state ] = array(
	'user_id' => 77,
	'status'  => 'pending',
	'started' => '2026-11-28T19:00:00+00:00',
);
$issued = $method->invoke( $connector, new LD3_Connect_Test_Request( array( 'state' => $state ) ) );
connect_expect( 'a valid pending state issues a token', true, is_array( $issued ) && isset( $issued['token'] ) );
connect_expect( 'the returned credential has the expected LD3 prefix', true, 0 === strpos( $issued['token'], 'ld3:' ) );
connect_expect( 'the active token is stored as a password hash', true, 0 === strpos( $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'] ?? '', 'password-hash:' ) );
connect_expect( 'the raw credential is not stored as the token hash', false, $issued['token'] === ( $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'] ?? '' ) );
connect_expect( 'the approving WordPress user is bound to the issued credential', 77, $GLOBALS['ld3_connect_options']['ld3_connector_token_user_id'] ?? null );
connect_expect( 'a successful exchange marks the pending state as issued', 'issued', $GLOBALS['ld3_connect_transients'][ 'ld3_connector_pending_' . $state ]['status'] ?? null );
connect_expect( 'the one-time claim remains until the browser callback or cleanup event', true, array_key_exists( 'ld3_connector_claim_' . $state, $GLOBALS['ld3_connect_options'] ) );

$token_hash = $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'];
$replay = $method->invoke( $connector, new LD3_Connect_Test_Request( array( 'state' => $state ) ) );
connect_expect( 'replaying an issued state is rejected', true, is_wp_error( $replay ) );
connect_expect( 'replayed state returns the invalid-state error', 'ld3_invalid_state', $replay->get_error_code() );
connect_expect( 'a replay cannot replace the original token hash', $token_hash, $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'] );

connect_reset();
$claimed_state = str_repeat( 'B', 32 );
$GLOBALS['ld3_connect_transients'][ 'ld3_connector_pending_' . $claimed_state ] = array(
	'user_id' => 77,
	'status'  => 'pending',
);
$GLOBALS['ld3_connect_options'][ 'ld3_connector_claim_' . $claimed_state ] = time();
$claimed = $method->invoke( $connector, new LD3_Connect_Test_Request( array( 'state' => $claimed_state ) ) );
connect_expect( 'a concurrent exchange claim blocks a second token issue', true, is_wp_error( $claimed ) );
connect_expect( 'an in-flight claim returns the invalid-state error', 'ld3_invalid_state', $claimed->get_error_code() );
connect_expect( 'a blocked concurrent exchange does not create a token', false, isset( $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'] ) );

connect_reset();
$invalid_user_state = str_repeat( 'C', 32 );
$GLOBALS['ld3_connect_transients'][ 'ld3_connector_pending_' . $invalid_user_state ] = array(
	'user_id' => 999,
	'status'  => 'pending',
);
$invalid_user = $method->invoke( $connector, new LD3_Connect_Test_Request( array( 'state' => $invalid_user_state ) ) );
connect_expect( 'a deleted approving user cannot receive a token', true, is_wp_error( $invalid_user ) );
connect_expect( 'a deleted approving user returns the invalid-user error', 'ld3_invalid_user', $invalid_user->get_error_code() );
connect_expect( 'a failed invalid-user exchange releases its temporary claim', false, isset( $GLOBALS['ld3_connect_options'][ 'ld3_connector_claim_' . $invalid_user_state ] ) );

connect_reset();
$bad_state = $method->invoke( $connector, new LD3_Connect_Test_Request( array( 'state' => 'bad-state' ) ) );
connect_expect( 'malformed state input is rejected', true, is_wp_error( $bad_state ) );
connect_expect( 'malformed state input never creates a token', false, isset( $GLOBALS['ld3_connect_options']['ld3_connector_token_hash'] ) );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} connect-flow tests passed.\n";
