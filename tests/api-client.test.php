<?php
/** Standalone behavioral tests for LD3_Api_Client; no WordPress install is required. */
define( 'ABSPATH', __DIR__ . '/../' );
define( 'LD3_CONNECTOR_DEFAULT_ORIGIN', 'https://ld3.example/' );
define( 'LD3_CONNECTOR_VERSION', '0.0.4' );

final class WP_Error {
	private $message;
	public function __construct( $message ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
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

require __DIR__ . '/../includes/class-ld3-api-client.php';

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
	expect_same( 'LD3-Connector-WordPress/0.0.4; https://wordpress.example/', $GLOBALS['ld3_test_request']['args']['user-agent'], 'User agent must identify plugin and site.' );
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

if ( count( $failures ) > 0 ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$test_count} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$test_count} tests passed.\n";

[executed on device: ottiliserver02 (ecb91313-4fd2-4027-9a92-0fdc54ec5cb9)]