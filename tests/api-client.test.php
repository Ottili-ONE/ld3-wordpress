<?php
/** Standalone behavioral tests for LD3_Api_Client and the connector callback surface; no WordPress install is required. */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'LD3_CONNECTOR_DEFAULT_ORIGIN', 'https://ld3.example/' );
define( 'LD3_CONNECTOR_VERSION', '0.1.0' );

final class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code_or_message, $message = null, $data = array() ) {
		$this->code = null === $message ? 'transport_error' : $code_or_message;
		$this->message = null === $message ? $code_or_message : $message;
		$this->data = $data;
	}
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

$GLOBALS['ld3_test_responses'] = array();
$GLOBALS['ld3_test_request'] = null;

function home_url( $path = '' ) { return 'https://wordpress.example' . $path; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['ld3_test_request'] = array( 'url' => $url, 'args' => $args );
	return array_shift( $GLOBALS['ld3_test_responses'] );
}
function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'] ?? 0;
}
function wp_remote_retrieve_body( $response ) { return $response['body'] ?? ''; }

$GLOBALS['ld3_test_options'] = array();
$GLOBALS['ld3_test_transients'] = array();
$GLOBALS['ld3_test_users'] = array();
$GLOBALS['ld3_test_settings_errors'] = array();
function get_option( $key, $default = false ) { return $GLOBALS['ld3_test_options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['ld3_test_options'][ $key ] = $value; return true; }
function add_option( $key, $value, $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $key, $GLOBALS['ld3_test_options'] ) ) { return false; }
	$GLOBALS['ld3_test_options'][ $key ] = $value;
	return true;
}
function delete_option( $key ) { unset( $GLOBALS['ld3_test_options'][ $key ] ); return true; }
function get_transient( $key ) { return $GLOBALS['ld3_test_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['ld3_test_transients'][ $key ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['ld3_test_transients'][ $key ] ); return true; }
function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) { return str_repeat( 'T', $length ); }
function wp_hash_password( $password ) { return 'wp-hash:' . hash( 'sha256', $password ); }
function wp_check_password( $password, $hash, $user_id = '' ) { return hash_equals( wp_hash_password( $password ), (string) $hash ); }
function get_userdata( $user_id ) { return $GLOBALS['ld3_test_users'][ (int) $user_id ] ?? false; }
function rest_ensure_response( $value ) { return $value; }
function current_user_can( $capability ) { return true; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function __( $text, $domain = '' ) { return $text; }
function add_settings_error( $setting, $code, $message, $type = 'error' ) { $GLOBALS['ld3_test_settings_errors'][] = compact( 'setting', 'code', 'message', 'type' ); }
function get_site_url() { return 'https://wordpress.example'; }
function get_current_user_id() { return 42; }

final class LD3_Test_Rest_Request {
	private $params;
	public function __construct( $params ) { $this->params = $params; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}

require __DIR__ . '/../includes/class-ld3-api-client.php';
define( 'LD3_CONNECTOR_SLUG', 'ld3-connector' );
require __DIR__ . '/../includes/class-ld3-connector.php';

$test_count = 0;
$failures = array();
function expect_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) );
	}
}
function expect_true( $actual, $message ) {
	if ( true !== $actual ) { throw new RuntimeException( $message ); }
}
function set_response( $response ) { $GLOBALS['ld3_test_responses'] = array( $response ); }
function test_case( $name, $callback ) {
	global $test_count, $failures;
	++$test_count;
	try {
		$callback();
		echo "PASS {$name}\n";
	} catch ( Throwable $error ) {
		$failures[] = $name . ': ' . $error->getMessage();
		echo "FAIL {$name}: {$error->getMessage()}\n";
	}
}

test_case( 'successful probe reports connection and sends the expected request', function () {
	set_response( array( 'response' => array( 'code' => 200 ), 'body' => '{"has_session":true,"company_id":"<b>company_123</b>"}' ) );
	$result = ( new LD3_Api_Client( 'https://ld3.example///', 7 ) )->check_site();
	expect_same( 'https://ld3.example/wp-json/ld3/v1/site', $GLOBALS['ld3_test_request']['url'], 'Probe URL must be normalized.' );
	expect_same( 7, $GLOBALS['ld3_test_request']['args']['timeout'], 'Configured timeout must reach WordPress HTTP API.' );
	expect_same( 2, $GLOBALS['ld3_test_request']['args']['redirection'], 'Redirect limit must stay bounded.' );
	expect_same( array( 'Accept' => 'application/json' ), $GLOBALS['ld3_test_request']['args']['headers'], 'Probe must request JSON.' );
	expect_same( 'LD3-Connector-WordPress/0.1.0; https://wordpress.example/', $GLOBALS['ld3_test_request']['args']['user-agent'], 'User agent must identify plugin and site.' );
	expect_same( true, $result['connected'], 'A session-bearing 200 response is connected.' );
	expect_same( true, $result['reachable'], 'A successful response is reachable.' );
	expect_same( 'company_123', $result['company_id'], 'Company ID must be sanitized.' );
	expect_same( 'ok', $result['reason'], 'Successful response reason.' );
	new DateTimeImmutable( $result['last_checked_at'] );
} );

test_case( 'default origin is used when no origin is supplied', function () {
	set_response( array( 'response' => array( 'code' => 401 ), 'body' => '' ) );
	$result = ( new LD3_Api_Client() )->check_site();
	expect_same( 'https://ld3.example', $result['origin'], 'Default origin must not retain a trailing slash.' );
	expect_same( 'https://ld3.example/wp-json/ld3/v1/site', $GLOBALS['ld3_test_request']['url'], 'Default probe URL.' );
} );

test_case( 'HTTP 200 without a session is reachable but not connected', function () {
	set_response( array( 'response' => array( 'code' => 200 ), 'body' => '{"has_session":false,"company_id":"company_ignored"}' ) );
	$result = ( new LD3_Api_Client( 'https://ld3.example' ) )->check_site();
	expect_same( false, $result['connected'], 'No session must not be reported as connected.' );
	expect_same( true, $result['reachable'], 'HTTP 200 proves reachability.' );
	expect_same( false, $result['has_session'], 'Session flag must be false.' );
	expect_same( 'company_ignored', $result['company_id'], 'The response company ID is retained as metadata even without an authenticated session.' );
	expect_same( 'reachable_no_session', $result['reason'], 'Reason must distinguish a reachable site without a session.' );
} );

test_case( 'malformed JSON on HTTP 200 safely becomes a reachable no-session result', function () {
	set_response( array( 'response' => array( 'code' => 200 ), 'body' => '{not-json' ) );
	$result = ( new LD3_Api_Client( 'https://ld3.example' ) )->check_site();
	expect_same( true, $result['reachable'], 'HTTP status still proves reachability.' );
	expect_same( false, $result['has_session'], 'Malformed JSON must not grant a session.' );
	expect_same( 'reachable_no_session', $result['reason'], 'Malformed body must use the no-session reason.' );
} );

test_case( '401 and 403 mean reachable authentication is required', function () {
	foreach ( array( 401, 403 ) as $status ) {
		set_response( array( 'response' => array( 'code' => $status ), 'body' => '' ) );
		$result = ( new LD3_Api_Client( 'https://ld3.example' ) )->check_site();
		expect_same( false, $result['connected'], "HTTP {$status} must not be connected." );
		expect_same( true, $result['reachable'], "HTTP {$status} must indicate reachability." );
		expect_same( 'reachable_auth_required', $result['reason'], "HTTP {$status} must be classified as auth-required." );
	}
} );

test_case( 'transport errors expose the WP error message and mark the origin unreachable', function () {
	set_response( new WP_Error( 'connection refused' ) );
	$result = ( new LD3_Api_Client( 'https://ld3.example' ) )->check_site();
	expect_same( false, $result['connected'], 'Transport failure must not be connected.' );
	expect_same( false, $result['reachable'], 'Transport failure is unreachable.' );
	expect_same( 'unreachable', $result['reason'], 'Transport failure reason.' );
	expect_same( 'connection refused', $result['detail'], 'Transport error detail must be preserved.' );
} );

test_case( 'unexpected HTTP statuses are not mistaken for reachability or authentication', function () {
	foreach ( array( 429, 500, 503 ) as $status ) {
		set_response( array( 'response' => array( 'code' => $status ), 'body' => '' ) );
		$result = ( new LD3_Api_Client( 'https://ld3.example' ) )->check_site();
		expect_same( false, $result['connected'], "HTTP {$status} must not be connected." );
		expect_same( false, $result['reachable'], "HTTP {$status} is not a successful reachability probe." );
		expect_same( 'http_' . $status, $result['reason'], "HTTP {$status} must retain its status code." );
	}
} );


function reset_connector_fixture() {
	$GLOBALS['ld3_test_options'] = array();
	$GLOBALS['ld3_test_transients'] = array();
	$GLOBALS['ld3_test_users'] = array( 42 => (object) array( 'ID' => 42, 'display_name' => 'Test Admin' ) );
	$GLOBALS['ld3_test_settings_errors'] = array();
	$_SERVER = array();
	$_POST = array();
	$_GET = array();
}
function add_pending_state( $state, $status = 'pending', $user_id = 42 ) {
	set_transient( 'ld3_connector_pending_' . $state, array( 'user_id' => $user_id, 'status' => $status, 'started' => '2026-11-28T00:00:00+00:00' ), 600 );
}

// One-time authorization state and token issuance must be harder to fake than a valid bearer token.
test_case( 'connect token is issued only for a valid pending state and stored as a hash', function () {
	reset_connector_fixture();
	$state = 'AbCdEf0123456789AbCdEf0123456789';
	add_pending_state( $state );
	$result = ( new LD3_Connector() )->rest_token( new LD3_Test_Rest_Request( array( 'state' => $state ) ) );
	$plain_token = str_repeat( 'T', 48 );

	expect_same( 'ld3:' . $plain_token, $result['token'], 'LD3 receives the one-time token with its protocol prefix.' );
	expect_same( 'https://wordpress.example', $result['site_url'], 'Token response must identify the issuing site.' );
	expect_same( $state, $result['state'], 'Token response must bind to the exact state.' );
	expect_same( wp_hash_password( $plain_token ), get_option( 'ld3_connector_token_hash' ), 'Only a password hash is persisted.' );
	expect_true( get_option( 'ld3_connector_token_hash' ) !== $plain_token, 'Plain token must never be stored.' );
	expect_same( 42, get_option( 'ld3_connector_token_user_id' ), 'Token must be bound to the initiating WordPress user.' );
	expect_same( 'issued', get_transient( 'ld3_connector_pending_' . $state )['status'], 'State must transition from pending to issued.' );
} );

test_case( 'malformed, missing and replayed connect states are rejected without issuing tokens', function () {
	reset_connector_fixture();
	$connector = new LD3_Connector();
	foreach ( array( '', 'short', '../etc/passwd', str_repeat( 'A', 65 ) ) as $bad_state ) {
		$error = $connector->rest_token( new LD3_Test_Rest_Request( array( 'state' => $bad_state ) ) );
		expect_true( $error instanceof WP_Error, 'Malformed state must return WP_Error.' );
		expect_same( 'ld3_invalid_state', $error->get_error_code(), 'Malformed state error code.' );
	}
	$state = 'AbCdEf0123456789AbCdEf0123456789';
	add_pending_state( $state, 'issued' );
	$error = $connector->rest_token( new LD3_Test_Rest_Request( array( 'state' => $state ) ) );
	expect_same( 'ld3_invalid_state', $error->get_error_code(), 'Already spent state cannot issue a second token.' );
	expect_same( array(), $GLOBALS['ld3_test_options'], 'Rejected states must not mutate token options.' );
} );

test_case( 'connect token is not issued when the initiating WordPress user has been deleted', function () {
	reset_connector_fixture();
	$GLOBALS['ld3_test_users'] = array();
	$state = 'AbCdEf0123456789AbCdEf0123456789';
	add_pending_state( $state );
	$error = ( new LD3_Connector() )->rest_token( new LD3_Test_Rest_Request( array( 'state' => $state ) ) );
	expect_true( $error instanceof WP_Error, 'Deleted user must return an error.' );
	expect_same( 'ld3_invalid_user', $error->get_error_code(), 'Deleted user error code.' );
	expect_same( array(), $GLOBALS['ld3_test_options'], 'No token is stored for a deleted user.' );
	expect_same( 'pending', get_transient( 'ld3_connector_pending_' . $state )['status'], 'A failed user check must not consume the pending state.' );
} );

test_case( 'bearer token authenticates only the stored user and preserves an existing identity', function () {
	reset_connector_fixture();
	$token = str_repeat( 'V', 48 );
	update_option( 'ld3_connector_token_hash', wp_hash_password( $token ) );
	update_option( 'ld3_connector_token_user_id', 42 );
	$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
	$connector = new LD3_Connector();
	expect_same( 42, $connector->authenticate_with_token( 0 ), 'Valid bearer token maps to its bound user.' );
	expect_same( 7, $connector->authenticate_with_token( 7 ), 'An already authenticated user is never replaced by the connector token.' );

	$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . str_repeat( 'X', 48 );
	expect_same( 0, $connector->authenticate_with_token( 0 ), 'Wrong bearer token must not authenticate.' );
	$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . str_repeat( 'V', 31 );
	update_option( 'ld3_connector_token_hash', wp_hash_password( str_repeat( 'V', 31 ) ) );
	expect_same( 0, $connector->authenticate_with_token( 0 ), 'Short tokens must be rejected even if their hash matches.' );
} );

test_case( 'token authentication supports the documented proxy and LD3 headers but rejects missing user binding', function () {
	reset_connector_fixture();
	$token = str_repeat( 'P', 48 );
	update_option( 'ld3_connector_token_hash', wp_hash_password( $token ) );
	update_option( 'ld3_connector_token_user_id', 42 );
	$connector = new LD3_Connector();

	$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
	expect_same( 42, $connector->authenticate_with_token( 0 ), 'Redirect authorization header must be honored.' );
	$_SERVER = array( 'HTTP_X_LD3_TOKEN' => $token );
	expect_same( 42, $connector->authenticate_with_token( 0 ), 'X-LD3-Token header must be honored.' );
	update_option( 'ld3_connector_token_user_id', 0 );
	expect_same( 0, $connector->authenticate_with_token( 0 ), 'Token hash without a positive user binding must not authenticate.' );
	$_SERVER = array();
	expect_same( 0, $connector->authenticate_with_token( 0 ), 'Missing token header must remain unauthenticated.' );
} );

test_case( 'successful browser callback consumes state and accepts only constrained identifiers', function () {
	reset_connector_fixture();
	$state = 'AbCdEf0123456789AbCdEf0123456789';
	add_pending_state( $state, 'issued' );
	$_GET = array(
		'ld3_connect' => 'callback',
		'ld3_state' => $state,
		'ld3_result' => 'connected',
		'ld3_company_id' => 'company_123',
		'ld3_session_id' => 'session-456',
	);
	$connector = new LD3_Connector();
	$connector->handle_actions();
	expect_same( 'company_123', get_option( 'ld3_connector_company_id' ), 'Valid company ID is stored.' );
	expect_same( 'session-456', get_option( 'ld3_connector_session_id' ), 'Valid session ID is stored.' );
	expect_same( false, get_transient( 'ld3_connector_pending_' . $state ), 'Callback consumes its one-time state.' );
} );

test_case( 'callback rejects invalid identifiers and cannot be replayed', function () {
	reset_connector_fixture();
	$state = 'AbCdEf0123456789AbCdEf0123456789';
	add_pending_state( $state, 'issued' );
	$_GET = array(
		'ld3_connect' => 'callback',
		'ld3_state' => $state,
		'ld3_result' => 'connected',
		'ld3_company_id' => 'company with spaces',
		'ld3_session_id' => str_repeat( 'S', 257 ),
	);
	$connector = new LD3_Connector();
	$connector->handle_actions();
	expect_same( false, get_option( 'ld3_connector_company_id' ), 'Invalid company ID is not persisted.' );
	expect_same( false, get_option( 'ld3_connector_session_id' ), 'Oversized session ID is not persisted.' );
	$errors_before = count( $GLOBALS['ld3_test_settings_errors'] );
	$connector->handle_actions();
	expect_same( $errors_before + 1, count( $GLOBALS['ld3_test_settings_errors'] ), 'Replayed callback reports a failed connection.' );
} );

if ( count( $failures ) > 0 ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$test_count} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$test_count} tests passed.\n";
