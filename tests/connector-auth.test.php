<?php
/** Standalone authentication contract tests; no WordPress installation is required. */
define( 'ABSPATH', __DIR__ . '/../' );

function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}
$GLOBALS['ld3_auth_options'] = array();
$GLOBALS['ld3_auth_filters'] = array();
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['ld3_auth_filters'][ $hook ] = $priority;
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ld3_auth_options'] ) ? $GLOBALS['ld3_auth_options'][ $key ] : $default;
}
function wp_check_password( $password, $hash, $user_id = 0 ) {
	return 77 === (int) $user_id && hash_equals( 'hashed:' . $password, (string) $hash );
}

require __DIR__ . '/../includes/class-ld3-seo-integration.php';
require __DIR__ . '/../includes/class-ld3-wordpress-api.php';
require __DIR__ . '/../includes/class-ld3-connector.php';

$connector = ( new ReflectionClass( 'LD3_Connector' ) )->newInstanceWithoutConstructor();
$method    = new ReflectionMethod( 'LD3_Connector', 'request_token' );
$method->setAccessible( true );
$init = new ReflectionMethod( 'LD3_Connector', 'init' );
$init->setAccessible( true );
$tests     = 0;
$failures  = array();

function auth_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

function auth_read_token( $connector, $method ) {
	return $method->invoke( $connector );
}

$init->invoke( $connector );
auth_expect( 'the token authenticator runs after WordPress cookie authentication', 30, $GLOBALS['ld3_auth_filters']['determine_current_user'] ?? null );

$secret = str_repeat( 'A', 48 );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode( 'ld3:ld3:' . $secret ) );
auth_expect( 'the actual LD3 Basic-auth transport accepts the prefixed connect credential', $secret, auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode( 'ld3:' . $secret ) );
auth_expect( 'Basic auth accepts a raw secret password', $secret, auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Bearer ld3:' . $secret );
auth_expect( 'Bearer auth accepts the connect-flow credential format', $secret, auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_X_LD3_TOKEN' => 'ld3:' . $secret );
auth_expect( 'X-LD3-Token accepts the connect-flow credential format', $secret, auth_read_token( $connector, $method ) );

$_SERVER = array(
	'PHP_AUTH_USER' => 'ld3',
	'PHP_AUTH_PW'   => 'ld3:' . $secret,
);
auth_expect( 'FastCGI Basic-auth variables are supported', $secret, auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode( 'administrator:' . $secret ) );
auth_expect( 'Basic auth rejects usernames other than ld3', '', auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Bearer too-short' );
auth_expect( 'short tokens are rejected before password-hash verification', '', auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Basic not-valid-base64%%%' );
auth_expect( 'malformed Basic credentials are rejected', '', auth_read_token( $connector, $method ) );

$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Digest ' . $secret );
auth_expect( 'unsupported authentication schemes are rejected', '', auth_read_token( $connector, $method ) );

$_SERVER = array();
auth_expect( 'missing credentials return an empty token', '', auth_read_token( $connector, $method ) );

$GLOBALS['ld3_auth_options'] = array(
	'ld3_connector_token_hash'    => 'hashed:' . $secret,
	'ld3_connector_token_user_id' => 77,
);
$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode( 'ld3:ld3:' . $secret ) );
auth_expect( 'a valid Basic credential authenticates as its bound WordPress user', 77, $connector->authenticate_with_token( 0 ) );
auth_expect( 'an existing WordPress identity is never replaced by the connector token', 19, $connector->authenticate_with_token( 19 ) );
$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat( 'B', 48 ) );
auth_expect( 'an invalid token never authenticates', 0, $connector->authenticate_with_token( 0 ) );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} authentication tests passed.\n";
