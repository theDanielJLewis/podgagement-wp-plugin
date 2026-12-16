<?php
/**
 * Connecting to a Podgagement account.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Two ways in: approving this site in Podgagement with OAuth, or pasting an API
 * key. Nothing contacts Podgagement until someone chooses one of them.
 */
class Connect {

	const PENDING = 'podgagement_connect_';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_podgagement_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_init', array( __CLASS__, 'finish' ) );
	}

	/**
	 * The settings screen, with a result to show.
	 *
	 * @param string $result What happened.
	 */
	private static function settings_url( $result ) {
		return add_query_arg( 'podgagement_result', $result, admin_url( 'admin.php?page=podgagement-settings' ) );
	}

	/**
	 * Encode bytes for a URL.
	 *
	 * @param string $bytes Raw bytes.
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE requires it.
	}

	/**
	 * Send the person to Podgagement to approve this site.
	 */
	public static function start() {
		check_admin_referer( 'podgagement_connect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You can’t change this site’s Podgagement connection.', 'podgagement' ), 403 );
		}
		$server = OAuth::server();
		$client = $server ? OAuth::client( $server ) : null;
		if ( ! $client || is_wp_error( $client ) ) {
			wp_safe_redirect( self::settings_url( 'unavailable' ) );
			exit;
		}
		$verifier = self::base64url( random_bytes( 32 ) );
		$state    = self::base64url( random_bytes( 24 ) );
		set_transient(
			self::PENDING . get_current_user_id(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
				'client'   => $client['client_id'],
			),
			15 * MINUTE_IN_SECONDS
		);
		$query = array(
			'response_type'         => 'code',
			'client_id'             => $client['client_id'],
			'redirect_uri'          => $client['redirect_uri'],
			'scope'                 => 'read',
			'state'                 => $state,
			'code_challenge'        => self::base64url( hash( 'sha256', $verifier, true ) ),
			'code_challenge_method' => 'S256',
		);
		wp_redirect( $client['endpoints']['authorization_endpoint'] . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Goes to the configured Podgagement app; see OAuth::server().
		exit;
	}

	/**
	 * Finish when Podgagement sends the person back.
	 */
	public static function finish() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The state value does a nonce's job here.
		if ( ! isset( $_GET['page'], $_GET['state'] ) || 'podgagement' !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$get   = static function ( $name ) {
			return isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		};
		$state = $get( 'state' );
		$code  = $get( 'code' );
		$error = $get( 'error' );
		$iss   = isset( $_GET['iss'] ) ? esc_url_raw( wp_unslash( $_GET['iss'] ) ) : '';
		// phpcs:enable

		$pending = get_transient( self::PENDING . get_current_user_id() );
		if ( ! is_array( $pending ) || ! hash_equals( $pending['state'], $state ) ) {
			wp_safe_redirect( self::settings_url( 'expired' ) );
			exit;
		}
		delete_transient( self::PENDING . get_current_user_id() );

		$server = OAuth::server();
		$client = $server ? OAuth::client( $server ) : null;
		// RFC 9207: the answer must come from the server this site asked.
		$wrong_server = '' !== $iss || ! empty( $server['iss'] ) ? untrailingslashit( $iss ) !== Options::app_url() : false;
		if ( ! $client || is_wp_error( $client ) || $client['client_id'] !== $pending['client'] || $wrong_server ) {
			wp_safe_redirect( self::settings_url( 'failed' ) );
			exit;
		}
		if ( '' === $code ) {
			wp_safe_redirect( self::settings_url( 'access_denied' === $error ? 'cancelled' : 'failed' ) );
			exit;
		}

		$tokens = OAuth::exchange( $client, $code, $pending['verifier'] );
		if ( is_wp_error( $tokens ) && 'podgagement_oauth_invalid_client' === $tokens->get_error_code() ) {
			OAuth::forget_client();
		}
		$result = is_wp_error( $tokens ) || empty( $tokens['refresh_token'] ) ? false : self::use_tokens( $tokens, $client );
		wp_safe_redirect( self::settings_url( true === $result ? 'connected' : 'failed' ) );
		exit;
	}

	/**
	 * Save tokens from an approval, replacing the old connection.
	 *
	 * @param array $tokens The token response.
	 * @param array $client The registration they were approved for.
	 * @return true|WP_Error
	 */
	public static function use_tokens( array $tokens, array $client ) {
		$me = Client::request( 'GET', '/me', array(), (string) $tokens['access_token'] );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$previous = Options::settings()['podcasts'];
		self::disconnect();
		Options::save_oauth( $tokens, $client, array( 'account' => self::account( $me ) ) );

		// Show what the person just approved. The approval page is where they choose.
		$reachable = Repository::podcasts();
		if ( ! is_wp_error( $reachable ) ) {
			$ids = array_column( $reachable, 'id' );
			Options::update_settings( array( 'podcasts' => array_merge( array_intersect( $previous, $ids ), $ids ) ) );
		}
		return true;
	}

	/**
	 * Check a pasted key with Podgagement, then save it.
	 *
	 * @param string $key API key.
	 * @return true|WP_Error
	 */
	public static function use_key( $key ) {
		$key = trim( (string) $key );
		if ( ! preg_match( '/^pgk_[\w-]{10,200}$/', $key ) ) {
			return new WP_Error( 'podgagement_bad_key', __( 'That isn’t a Podgagement API key. Keys start with “pgk_”.', 'podgagement' ), array( 'status' => 400 ) );
		}
		$me = Client::request( 'GET', '/me', array(), $key );
		if ( is_wp_error( $me ) ) {
			return $me;
		}

		self::disconnect();
		Options::save_connection(
			$key,
			array(
				'account'   => self::account( $me ),
				'can_write' => in_array( 'write', isset( $me['apiKey']['scopes'] ) ? (array) $me['apiKey']['scopes'] : array(), true ),
			)
		);

		// Turn the podcast on when there's only one.
		if ( ! Options::settings()['podcasts'] ) {
			$reachable = Repository::podcasts();
			if ( ! is_wp_error( $reachable ) && 1 === count( $reachable ) ) {
				Options::update_settings( array( 'podcasts' => array_column( $reachable, 'id' ) ) );
			}
		}
		return true;
	}

	/**
	 * The person's name from get_me.
	 *
	 * @param array $me The answer.
	 */
	private static function account( array $me ) {
		$user = isset( $me['user'] ) ? $me['user'] : array();
		return sanitize_text_field( trim( ( isset( $user['firstName'] ) ? $user['firstName'] : '' ) . ' ' . ( isset( $user['lastName'] ) ? $user['lastName'] : '' ) ) );
	}

	/**
	 * Forget the connection. An OAuth grant is also revoked in Podgagement; a
	 * pasted key might be in use somewhere else, so it's left alone.
	 */
	public static function disconnect() {
		if ( ! Options::has_constant_key() ) {
			OAuth::revoke();
		}
		Options::delete_connection();
		Repository::flush();
	}
}
