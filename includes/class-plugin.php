<?php
/**
 * Starts each part of the plugin.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
class Plugin {

	/**
	 * Hook everything up.
	 */
	public static function init() {
		Repository::init();
		Embeds::init();
		Shortcodes::init();
		Blocks::init();
		Sidebar_Widgets::init();
		Pictures::init();
		Placements::init();
		Rest::init();
		if ( is_admin() ) {
			Connect::init();
			Admin::init();
		}
	}

	/**
	 * Stop background refreshes. Settings stay, in case the plugin comes back.
	 */
	public static function deactivate() {
		wp_unschedule_hook( Repository::REFRESH_HOOK );
	}

	/**
	 * Register one of the stylesheets in assets/css. Its address changes whenever the
	 * file does, so browsers never pair an old copy with newer HTML.
	 *
	 * @param string   $handle Style handle.
	 * @param string   $name   File name, without its extension.
	 * @param string[] $needs  Handles to load first.
	 */
	public static function register_style( $handle, $name, array $needs = array() ) {
		$file = "assets/css/{$name}.css";
		wp_register_style( $handle, PODGAGEMENT_URL . $file, $needs, PODGAGEMENT_VERSION . '.' . filemtime( PODGAGEMENT_DIR . $file ) );
	}

	/**
	 * Whether a string is a Podgagement ID.
	 *
	 * @param mixed $id Possible ID.
	 */
	public static function is_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^[a-f\d]{24}$/i', $id );
	}

	/**
	 * A cleaned ID, or an empty string.
	 *
	 * @param mixed $id Possible ID.
	 */
	public static function clean_id( $id ) {
		$id = is_string( $id ) ? strtolower( trim( $id ) ) : '';
		return self::is_id( $id ) ? $id : '';
	}
}
