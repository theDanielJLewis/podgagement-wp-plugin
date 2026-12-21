<?php
/**
 * What the plugin needs from the server and WordPress.
 *
 * This file loads before anything else, so it uses only syntax that older PHP
 * can read. That way an old server gets an explanation instead of an error.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the requirements, and explains any that aren't met.
 *
 * WordPress checks "Requires PHP" and "Requires at least" only when a plugin is
 * activated. PHP or WordPress can be downgraded afterwards, so check on every load.
 */
class Requirements {

	/**
	 * Lowest PHP version. Keep it the same as "Requires PHP" in podgagement.php.
	 */
	const PHP = '7.4';

	/**
	 * Lowest WordPress version. Keep it the same as "Requires at least" in podgagement.php.
	 */
	const WP = '6.6';

	/**
	 * The first requirement this site doesn't meet.
	 *
	 * @param string|null $php        PHP version, or null for this server's.
	 * @param string|null $wp         WordPress version, or null for this site's.
	 * @param bool|null   $has_sodium Whether Sodium encryption is available, or null to check.
	 * @return string "php", "wp", "sodium", or an empty string when everything is there.
	 */
	public static function missing( $php = null, $wp = null, $has_sodium = null ) {
		$php = null === $php ? PHP_VERSION : $php;
		if ( null === $wp ) {
			$wp = isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : '0';
		}
		if ( null === $has_sodium ) {
			// WordPress adds these functions itself when PHP's extension is missing.
			$has_sodium = function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'sodium_crypto_secretbox_open' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' );
		}

		if ( version_compare( $php, self::PHP, '<' ) ) {
			return 'php';
		}
		// Like WordPress, count a beta or release candidate as its release.
		$wp = strtok( (string) $wp, '-' );
		if ( version_compare( $wp, self::WP, '<' ) ) {
			return 'wp';
		}
		return $has_sodium ? '' : 'sodium';
	}

	/**
	 * Explain what's missing on the Plugins screen and the dashboard, instead of
	 * running the rest of the plugin.
	 *
	 * @param string $missing From missing().
	 */
	public static function explain( $missing ) {
		add_action(
			'admin_notices',
			function () use ( $missing ) {
				Requirements::notice( $missing );
			}
		);
		add_action(
			'network_admin_notices',
			function () use ( $missing ) {
				Requirements::notice( $missing );
			}
		);
	}

	/**
	 * Print the notice, for people who can do something about it.
	 *
	 * @param string $missing From missing().
	 */
	public static function notice( $missing ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'activate_plugins' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network', 'dashboard', 'dashboard-network' ), true ) ) {
			return;
		}
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( self::message( $missing ) ) );
	}

	/**
	 * What's wrong, and what to do about it.
	 *
	 * @param string $missing From missing().
	 */
	public static function message( $missing ) {
		switch ( $missing ) {
			case 'php':
				/* translators: 1: required PHP version, 2: this server's PHP version. */
				return sprintf( __( 'Podgagement isn’t running because it needs PHP %1$s or later, and this server has PHP %2$s. Ask your host to update PHP.', 'podgagement' ), self::PHP, PHP_VERSION );
			case 'wp':
				/* translators: 1: required WordPress version, 2: this site's WordPress version. */
				return sprintf( __( 'Podgagement isn’t running because it needs WordPress %1$s or later, and this site has WordPress %2$s. Update WordPress to use it.', 'podgagement' ), self::WP, isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : '?' );
			case 'sodium':
				return __( 'Podgagement isn’t running because this server can’t encrypt the connection it saves. Ask your host to turn on PHP’s Sodium extension.', 'podgagement' );
		}
		return '';
	}
}
