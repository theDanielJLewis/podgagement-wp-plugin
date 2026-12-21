<?php
/**
 * Activates the plugin in a WordPress that hasn't loaded it yet, the way the
 * Plugins screen does, and prints what changed as JSON on its last line.
 *
 * The test bootstrap loads the plugin before any test runs, so
 * activation-test.php runs this in its own process instead.
 *
 * @package Podgagement
 */

$podgagement_root = dirname( __DIR__, 2 );
require $podgagement_root . '/vendor/autoload.php';

// Its own freshly installed tables, which the plugin has never touched.
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config-fresh.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $podgagement_root . '/vendor/yoast/phpunit-polyfills' );
define( 'WPMU_PLUGIN_DIR', __DIR__ . '/no-mu-plugins' );

$podgagement_tests = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';
require_once $podgagement_tests . '/includes/functions.php';
require $podgagement_tests . '/includes/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

/**
 * Every saved option, autoloaded or not.
 */
function podgagement_fresh_options() {
	global $wpdb;
	wp_cache_flush();
	return $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options}", OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

$podgagement_plugin   = 'podgagement/podgagement.php';
$podgagement_requests = array();
// Stay offline, and note every request made from here on.
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) use ( &$podgagement_requests ) {
		$podgagement_requests[] = $url;
		return new WP_Error( 'offline', 'Tests stay offline.' );
	},
	10,
	3
);

$podgagement_before = podgagement_fresh_options();
$podgagement_loaded = class_exists( 'Podgagement\Plugin', false );
// WordPress returns an error if loading or activating prints anything.
$podgagement_result = activate_plugin( $podgagement_plugin );
$podgagement_after  = podgagement_fresh_options();

$podgagement_changed = array();
foreach ( array_keys( $podgagement_before + $podgagement_after ) as $podgagement_name ) {
	$podgagement_old = isset( $podgagement_before[ $podgagement_name ] ) ? $podgagement_before[ $podgagement_name ]->option_value : null;
	$podgagement_new = isset( $podgagement_after[ $podgagement_name ] ) ? $podgagement_after[ $podgagement_name ]->option_value : null;
	// WordPress itself records the activation in these.
	if ( $podgagement_old !== $podgagement_new && ! in_array( $podgagement_name, array( 'active_plugins', 'recently_activated' ), true ) ) {
		$podgagement_changed[] = $podgagement_name;
	}
}

echo "\n" . wp_json_encode(
	array(
		'loaded_before' => $podgagement_loaded,
		'error'         => is_wp_error( $podgagement_result ) ? $podgagement_result->get_error_code() . ': ' . $podgagement_result->get_error_message() : '',
		'active'        => in_array( $podgagement_plugin, (array) maybe_unserialize( $podgagement_after['active_plugins']->option_value ), true ),
		'loaded_after'  => class_exists( 'Podgagement\Plugin', false ),
		'requests'      => $podgagement_requests,
		'changed'       => $podgagement_changed,
	)
);
