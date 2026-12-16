<?php
/**
 * Development only: use the mock Podgagement API (npm run mock-api), or a local
 * copy of the app. In Docker, the server reaches either one at a different
 * address than browsers do.
 *
 * @package Podgagement
 */

// Set PODGAGEMENT_APP_URL in wp-config.php to use another app, such as a local copy.
defined( 'PODGAGEMENT_APP_URL' ) || define( 'PODGAGEMENT_APP_URL', 'http://localhost:4010' );

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		$local = 'http://localhost:';
		if ( false !== $response || ! file_exists( '/.dockerenv' ) || 0 !== strpos( PODGAGEMENT_APP_URL, $local ) || 0 !== strpos( $url, PODGAGEMENT_APP_URL . '/' ) ) {
			return $response;
		}
		return wp_remote_request( 'http://host.docker.internal:' . substr( $url, strlen( $local ) ), $args );
	},
	10,
	3
);

/**
 * Everything here that isn't in the zip, so Tools > Plugin Check looks only at
 * what ships. Starting with "/" means it's at the top of the plugin's folder.
 *
 * @param string[] $ignored Names Plugin Check already skips.
 */
function podgagement_dev_ignore_unshipped( $ignored ) {
	$folder  = WP_PLUGIN_DIR . '/podgagement';
	$package = json_decode( file_get_contents( $folder . '/package.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	foreach ( array_diff( scandir( $folder ), array( '.', '..' ), $package['files'] ) as $name ) {
		$ignored[] = '/' . $name;
	}
	return $ignored;
}
add_filter( 'wp_plugin_check_ignore_directories', 'podgagement_dev_ignore_unshipped' );
add_filter( 'wp_plugin_check_ignore_files', 'podgagement_dev_ignore_unshipped' );
