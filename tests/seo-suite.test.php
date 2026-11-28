<?php
/**
 * Runs the isolated SEO adapter contract tests.
 *
 * The connector CI job already invokes tests/api-client.test.php. That entrypoint includes this
 * runner so the five plugin contracts are checked by the existing workflow without requiring
 * additional GitHub workflow permissions.
 */
$tests = array(
	'seo-adapter.test.php',
	'seo-yoast-ability.test.php',
	'seo-aioseo.test.php',
	'seo-seopress.test.php',
	'seo-tsf.test.php',
);

foreach ( $tests as $test ) {
	$path = __DIR__ . '/' . $test;
	if ( ! is_file( $path ) ) {
		fwrite( STDERR, "Missing SEO adapter test: {$path}\n" );
		exit( 1 );
	}
	echo "\n=== {$test} ===\n";
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $path );
	passthru( $command, $status );
	if ( 0 !== $status ) {
		fwrite( STDERR, "SEO adapter test failed: {$test} (exit {$status})\n" );
		exit( $status );
	}
}
echo "\nAll SEO adapter contracts passed.\n";
