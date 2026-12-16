<?php
/**
 * Loads WordPress and the plugin for tests.
 *
 * @package Podgagement
 */

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
// Keeps the development must-use plugin, and its mock server, out of tests.
define( 'WPMU_PLUGIN_DIR', __DIR__ . '/no-mu-plugins' );

$podgagement_tests = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';
require_once $podgagement_tests . '/includes/functions.php';
tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/podgagement.php';
	}
);
require $podgagement_tests . '/includes/bootstrap.php';
require __DIR__ . '/class-podgagement-testcase.php';
