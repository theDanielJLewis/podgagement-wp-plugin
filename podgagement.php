<?php
/**
 * Plugin Name:       Podgagement
 * Plugin URI:        https://podgagement.com
 * Description:       Show your podcast's ratings, reviews, rankings, and feedback forms from Podgagement anywhere on your WordPress site.
 * Version:           1.0.0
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

define( 'PODGAGEMENT_VERSION', '1.0.0' );
define( 'PODGAGEMENT_FILE', __FILE__ );
define( 'PODGAGEMENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PODGAGEMENT_URL', plugin_dir_url( __FILE__ ) );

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

register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );
