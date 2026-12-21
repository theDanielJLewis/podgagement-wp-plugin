<?php
/**
 * Removes everything the plugin saved.
 *
 * @package Podgagement
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Another copy of the plugin, in another folder, is active and still uses these
// settings. Loading this copy's classes too would also be a fatal error.
if ( defined( 'PODGAGEMENT_FILE' ) ) {
	return;
}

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
