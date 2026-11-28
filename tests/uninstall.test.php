<?php
/** Standalone tests for uninstall cleanup, including persistent-object-cache transient discovery. */
define( 'WP_UNINSTALL_PLUGIN', true );

$GLOBALS['ld3_deleted_options'] = array();
$GLOBALS['ld3_deleted_transients'] = array();
$GLOBALS['ld3_cleared_hooks'] = array();
$GLOBALS['ld3_cron'] = array();
$GLOBALS['ld3_db_option_names'] = array();

function delete_option( $name ) {
	$GLOBALS['ld3_deleted_options'][] = $name;
	return true;
}
function delete_transient( $name ) {
	$GLOBALS['ld3_deleted_transients'][] = $name;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	$GLOBALS['ld3_cleared_hooks'][] = $hook;
	return 1;
}
function _get_cron_array() {
	return $GLOBALS['ld3_cron'];
}

final class LD3_Test_WPDB {
	public $options = 'wp_options';
	public $prepared = array();

	public function esc_like( $value ) {
		return addcslashes( $value, '_%\\' );
	}

	public function prepare( $query, ...$args ) {
		$this->prepared = $args;
		return $query;
	}

	public function get_col( $query ) {
		return $GLOBALS['ld3_db_option_names'];
	}
}
$wpdb = new LD3_Test_WPDB();

$cache_state = 'CacheState0123456789ABCDEF12345678';
$GLOBALS['ld3_cron'] = array(
	1700000000 => array(
		'ld3_connector_cleanup_claim' => array(
			'event-one' => array( 'args' => array( $cache_state ) ),
			'event-invalid' => array( 'args' => array( '../not-a-state' ) ),
		),
	),
);
$db_state = 'DatabaseState0123456789ABCDEF1234';
$GLOBALS['ld3_db_option_names'] = array(
	'ld3_connector_claim_' . $db_state,
	'_transient_ld3_connector_pending_' . $db_state,
	'_transient_timeout_ld3_connector_pending_' . $db_state,
	'_transient_ld3_connector_pending_invalid',
);

require __DIR__ . '/../uninstall.php';

$tests = 0;
$failures = array();
function uninstall_expect( $name, $expected, $actual ) {
	global $tests, $failures;
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = $name . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
		echo "FAIL {$name}\n";
	} else {
		echo "PASS {$name}\n";
	}
}

uninstall_expect( 'the primary connector options are removed', true, in_array( 'ld3_connector_token_hash', $GLOBALS['ld3_deleted_options'], true ) );
uninstall_expect( 'the connection notice option is removed', true, in_array( 'ld3_connector_notice_dismissed', $GLOBALS['ld3_deleted_options'], true ) );
uninstall_expect( 'the scheduled hook is cleared after its state arguments are inspected', array( 'ld3_connector_cleanup_claim' ), $GLOBALS['ld3_cleared_hooks'] );
uninstall_expect( 'a pending transient held only in the persistent object cache is deleted', true, in_array( 'ld3_connector_pending_' . $cache_state, $GLOBALS['ld3_deleted_transients'], true ) );
uninstall_expect( 'the claim belonging to a cache-only pending state is deleted', true, in_array( 'ld3_connector_claim_' . $cache_state, $GLOBALS['ld3_deleted_options'], true ) );
uninstall_expect( 'database-backed pending transients are deleted through the transient API', true, in_array( 'ld3_connector_pending_' . $db_state, $GLOBALS['ld3_deleted_transients'], true ) );
uninstall_expect( 'database-backed claim options are deleted through the option API', true, in_array( 'ld3_connector_claim_' . $db_state, $GLOBALS['ld3_deleted_options'], true ) );
uninstall_expect( 'legacy one-time token transient is deleted', true, in_array( 'ld3_connector_new_token', $GLOBALS['ld3_deleted_transients'], true ) );
uninstall_expect( 'malformed transient suffixes are ignored', false, in_array( 'ld3_connector_pending_invalid', $GLOBALS['ld3_deleted_transients'], true ) );
uninstall_expect( 'the options-table lookup is parameterized with connector-owned prefixes', 3, count( $wpdb->prepared ) );

if ( ! empty( $failures ) ) {
	fwrite( STDERR, "\n" . count( $failures ) . " of {$tests} uninstall tests failed.\n" . implode( "\n", $failures ) . "\n" );
	exit( 1 );
}
echo "\n{$tests} uninstall tests passed.\n";
