<?php
/**
 * Removes everything the plugin saved.
 *
 * @package Podgagement
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Every copy of the plugin shares these settings. While another copy, in another
// folder, is still installed, leave them for it. It may be active on only some sites
// of a network, so look for it on disk rather than in what this request loaded. And
// if it is loaded here, loading this copy's classes too would be a fatal error.
$podgagement_copies = glob( WP_PLUGIN_DIR . '/*/podgagement.php' );
$podgagement_copies = false === $podgagement_copies ? array() : $podgagement_copies;
if ( defined( 'PODGAGEMENT_FILE' ) ) {
	$podgagement_copies[] = PODGAGEMENT_FILE;
}
foreach ( $podgagement_copies as $podgagement_copy ) {
	if ( realpath( dirname( $podgagement_copy ) ) !== realpath( __DIR__ ) && 'podgagement' === get_file_data( $podgagement_copy, array( 'domain' => 'Text Domain' ) )['domain'] ) {
		return;
	}
}
unset( $podgagement_copies, $podgagement_copy );

foreach ( array( 'plugin', 'options', 'oauth' ) as $podgagement_file ) {
	require_once __DIR__ . "/includes/class-{$podgagement_file}.php";
}

/**
 * Remove this site's settings and saved copies.
 */
function podgagement_uninstall_site() {
	global $wpdb;
	// Revoke this site's access in Podgagement.
	Podgagement\OAuth::revoke();
	foreach ( array( 'podgagement_settings', 'podgagement_connection', 'podgagement_oauth_client', 'podgagement_cache_version', 'widget_podgagement_widget', 'widget_podgagement_reviews' ) as $option ) {
		delete_option( $option );
	}
	wp_unschedule_hook( 'podgagement_refresh' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- There's no API for deleting transients by prefix.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_podgagement_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_podgagement_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $podgagement_site ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		switch_to_blog( $podgagement_site );
		podgagement_uninstall_site();
		restore_current_blog();
	}
} else {
	podgagement_uninstall_site();
}
