<?php
/**
 * Plugin Name:       Podgagement
 * Plugin URI:        https://podgagement.com
 * Description:       Show your podcast's ratings, reviews, rankings, and feedback forms from Podgagement anywhere on your WordPress site.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Daniel J. Lewis
 * Author URI:        https://theaudacitytopodcast.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       podgagement
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

// Another copy of the plugin, in another folder, is already running. Loading this
// one too would declare everything twice, which PHP stops with a fatal error.
// This file declares nothing by name, because PHP declares named functions before
// it runs any of the file, even ones after this return. And it uses nothing from
// the other copy, which may be an older version.
if ( defined( 'PODGAGEMENT_FILE' ) ) {
	// Translated only when shown: translating while plugins load is too early.
	$podgagement_message = static function () {
		return sprintf(
			/* translators: %s: folder of the copy that's running, in wp-content/plugins. */
			__( 'Another copy of Podgagement, in the “%s” folder, is already active. Use only one copy: deactivate and delete the other.', 'podgagement' ),
			dirname( plugin_basename( PODGAGEMENT_FILE ) )
		);
	};
	// Stop this copy from activating, and say why instead of failing with an error.
	register_activation_hook(
		__FILE__,
		static function () use ( $podgagement_message ) {
			wp_die( esc_html( $podgagement_message() ), esc_html__( 'Podgagement wasn’t activated', 'podgagement' ), array( 'back_link' => true ) );
		}
	);
	// Both can already be active if one was added outside WordPress. Only the first one runs.
	$podgagement_notice = static function () use ( $podgagement_message ) {
		$screen = get_current_screen();
		if ( current_user_can( 'activate_plugins' ) && $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $podgagement_message() ) );
		}
	};
	add_action( 'admin_notices', $podgagement_notice );
	add_action( 'network_admin_notices', $podgagement_notice );
	unset( $podgagement_message, $podgagement_notice );
	return;
}

define( 'PODGAGEMENT_VERSION', '1.0.1' );
define( 'PODGAGEMENT_FILE', __FILE__ );
define( 'PODGAGEMENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PODGAGEMENT_URL', plugin_dir_url( __FILE__ ) );

// Stop background refreshes. Settings stay, in case the plugin comes back. This
// needs nothing else from the plugin, so it works even when a missing requirement
// stopped the rest from loading.
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_unschedule_hook( 'podgagement_refresh' );
	}
);

require_once PODGAGEMENT_DIR . 'includes/class-requirements.php';
// Explain what's missing instead of loading code that would fail without it.
if ( '' !== Requirements::missing() ) {
	Requirements::explain( Requirements::missing() );
	return;
}

foreach ( array( 'options', 'client', 'oauth', 'repository', 'embeds', 'reviews', 'render', 'shortcodes', 'shortcode-docs', 'shortcode-example', 'pictures', 'blocks', 'sidebar-widgets', 'placements', 'connect', 'rest', 'admin', 'plugin' ) as $podgagement_file ) {
	require_once PODGAGEMENT_DIR . "includes/class-{$podgagement_file}.php";
}
unset( $podgagement_file );

Plugin::init();
