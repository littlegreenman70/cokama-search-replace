<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cokama\SearchReplace
 */

$cokama_sr_root = dirname( __DIR__ );

require_once $cokama_sr_root . '/vendor/autoload.php';

$cokama_sr_prefixed = $cokama_sr_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_sr_prefixed ) ) {
	require_once $cokama_sr_prefixed;
}

$cokama_sr_suite = getenv( 'COKAMA_SR_TESTSUITE' );
if ( ! $cokama_sr_suite ) {
	$cokama_sr_suite = 'unit';
}

if ( 'integration' === $cokama_sr_suite ) {
	$cokama_sr_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_sr_wp_tests ) {
		$cokama_sr_wp_tests = $cokama_sr_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_sr_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_sr_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $cokama_sr_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $cokama_sr_root ) {
			$plugin = $cokama_sr_root . '/cokama-search-replace.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
			}
		}
	);

	require_once $cokama_sr_wp_tests . '/includes/bootstrap.php';
}
