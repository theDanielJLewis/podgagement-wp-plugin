<?php
/**
 * The OAuth client: finds Podgagement's OAuth server, registers this site with
 * it, trades codes for tokens, keeps the access token fresh, and revokes.
 *
 * Standards: RFC 8414 (discovery), RFC 7591 (registration), RFC 6749 and PKCE
 * (RFC 7636), RFC 9207 (the iss parameter), and RFC 7009 (revocation).
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to Podgagement's OAuth endpoints.
 */
class OAuth {

	const DISCOVERY = 'podgagement_oauth_server';
	const CLIENT    = 'podgagement_oauth_client';

	/**
	 * Where Podgagement sends people back to. Registered with Podgagement, so it
	 * must not change between registering and connecting.
	 */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=podgagement' );
	}

	/**
	 * Podgagement's OAuth server metadata, or null when it can't be used.
	 *
	 * This contacts Podgagement, so only call it after someone presses Connect.
	 *
	 * @return array|null
	 */
	public static function server() {
		$server = get_transient( self::DISCOVERY );
		if ( false === $server ) {
			$response = self::send( 'GET', Options::app_url() . '/.well-known/oauth-authorization-server' );
			$server   = is_wp_error( $response ) ? array() : self::check_server( $response );
			// Failures aren't kept, so pressing Connect again really tries again.
			if ( $server ) {
				set_transient( self::DISCOVERY, $server, DAY_IN_SECONDS );
			}
		}
		return $server ? $server : null;
	}

	/**
	 * Keep the metadata this plugin needs, if it's usable and safe.
	 *
	 * @param array $data The metadata document.
	 * @return array Empty if it can't be used.
	 */
	private static function check_server( array $data ) {
		$issuer = Options::app_url();
		// Only ever send people, codes, and secrets to the app this site is set up for.
		if ( ! isset( $data['issuer'] ) || untrailingslashit( (string) $data['issuer'] ) !== $issuer ) {
			return array();
		}
		$server = array( 'issuer' => $issuer );
		foreach ( array( 'authorization_endpoint', 'token_endpoint', 'registration_endpoint', 'revocation_endpoint' ) as $name ) {
			$url = isset( $data[ $name ] ) ? (string) $data[ $name ] : '';
			if ( 0 !== strpos( $url, $issuer . '/' ) ) {
				if ( 'revocation_endpoint' === $name ) {
					continue;
				}
				return array();
			}
			$server[ $name ] = $url;
		}
		$supports = static function ( $field, $value ) use ( $data ) {
			return isset( $data[ $field ] ) && in_array( $value, (array) $data[ $field ], true );
		};
		if ( ! $supports( 'code_challenge_methods_supported', 'S256' ) || ( isset( $data['response_types_supported'] ) && ! $supports( 'response_types_supported', 'code' ) ) ) {
			return array();
		}
		$server['iss'] = ! empty( $data['authorization_response_iss_parameter_supported'] );
		return $server;
	}

	/**
	 * This site's registration with Podgagement, made if needed.
	 *
	 * @param array $server From server().
	 * @return array|WP_Error client_id, client_secret, and endpoints.
	 */
	public static function client( array $server ) {
		$endpoints = array_intersect_key( $server, array_flip( array( 'authorization_endpoint', 'token_endpoint', 'revocation_endpoint' ) ) );
		$client    = self::saved_client();
		if ( $client && $server['issuer'] === $client['issuer'] && self::redirect_uri() === $client['redirect_uri'] ) {
			if ( $client['endpoints'] !== $endpoints ) {
				$saved              = get_option( self::CLIENT );
				$saved['endpoints'] = $endpoints;
				update_option( self::CLIENT, $saved, false );
				$client['endpoints'] = $endpoints;
			}
			return $client;
		}

		$response = self::send(
			'POST',
			$server['registration_endpoint'],
			array(
				'json' => array(
					'client_name'                => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'client_uri'                 => home_url( '/' ),
					'redirect_uris'              => array( self::redirect_uri() ),
					'grant_types'                => array( 'authorization_code', 'refresh_token' ),
					'response_types'             => array( 'code' ),
					'token_endpoint_auth_method' => 'client_secret_basic',
					'scope'                      => 'read',
					'software_id'                => 'podgagement-wordpress',
					'software_version'           => defined( 'PODGAGEMENT_VERSION' ) ? PODGAGEMENT_VERSION : '',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( empty( $response['client_id'] ) || empty( $response['client_secret'] ) ) {
			return new WP_Error( 'podgagement_oauth_registration', __( 'Podgagement didn’t register this site. Try again later.', 'podgagement' ) );
		}
		$client = array(
			'issuer'        => $server['issuer'],
			'redirect_uri'  => self::redirect_uri(),
			'client_id'     => (string) $response['client_id'],
			'client_secret' => (string) $response['client_secret'],
			'endpoints'     => $endpoints,
		);
		update_option(
			self::CLIENT,
			array_merge( $client, array( 'client_secret' => Options::encrypt( $client['client_secret'] ) ) ),
			false
		);
		return $client;
	}

	/**
	 * The saved registration, or null.
	 *
	 * @return array|null
	 */
	private static function saved_client() {
		return self::readable_client( get_option( self::CLIENT ) );
	}

	/**
	 * The registration the current connection was approved with. Registering
	 * again, such as after the site's address changes, doesn't change it.
	 *
	 * @return array|null
	 */
	private static function connected_client() {
		$connection = Options::connection();
		return self::readable_client( isset( $connection['client'] ) ? $connection['client'] : null );
	}

	/**
	 * A stored registration with its secret decrypted, or null.
	 *
	 * @param mixed $client Stored value.
	 * @return array|null
	 */
	private static function readable_client( $client ) {
		if ( ! is_array( $client ) || empty( $client['client_id'] ) || empty( $client['endpoints'] ) ) {
			return null;
		}
		$client['client_secret'] = Options::decrypt( isset( $client['client_secret'] ) ? $client['client_secret'] : '' );
		return '' === $client['client_secret'] ? null : $client;
	}

	/**
	 * Forget the registration, so the next connection registers again.
	 */
	public static function forget_client() {
		delete_option( self::CLIENT );
	}

	/**
	 * Trade a code from the authorization page for tokens.
	 *
	 * @param array  $client   From client().
	 * @param string $code     The code.
	 * @param string $verifier The PKCE verifier.
	 * @return array|WP_Error The token response.
	 */
	public static function exchange( array $client, $code, $verifier ) {
		return self::token(
			$client,
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => $client['redirect_uri'],
				'code_verifier' => $verifier,
			)
		);
	}

	/**
	 * The bearer token for API calls: the pasted API key, or a current access
	 * token, refreshed when it's about to expire.
	 *
	 * @param bool $force Refresh even if the access token looks current.
	 * @return string|WP_Error Empty string when not connected.
	 */
	public static function bearer( $force = false ) {
		$connection = Options::connection();
		if ( Options::has_constant_key() || ! isset( $connection['source'] ) || 'oauth' !== $connection['source'] ) {
			return Options::api_key();
		}
		$access = Options::decrypt( isset( $connection['access'] ) ? $connection['access'] : '' );
		if ( ! $force && '' !== $access && (int) $connection['expires'] > time() + MINUTE_IN_SECONDS ) {
			return $access;
		}
		return self::refresh();
	}

	/**
	 * Get a new access token. Refresh tokens don't change, so two requests
	 * refreshing at once both succeed.
	 *
	 * @return string|WP_Error
	 */
	private static function refresh() {
		$id      = Options::connection_id();
		$refresh = Options::refresh_token();
		$client  = self::connected_client();
		if ( '' === $refresh ) {
			return '';
		}
		if ( ! $client ) {
			return Options::mark_invalid( $id, true ) ? self::rejected() : self::bearer();
		}
		$tokens = self::token(
			$client,
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $refresh,
			)
		);
		if ( is_wp_error( $tokens ) ) {
			$code  = $tokens->get_error_code();
			$saved = self::saved_client();
			if ( 'podgagement_oauth_invalid_client' === $code && $saved && $saved['client_id'] === $client['client_id'] ) {
				self::forget_client();
			}
			if ( in_array( $code, array( 'podgagement_oauth_invalid_grant', 'podgagement_oauth_invalid_client' ), true ) ) {
				return Options::mark_invalid( $id, true ) ? self::rejected() : self::bearer();
			}
			// Podgagement is unreachable or busy: try again next time.
			return $tokens;
		}
		// Someone may have reconnected while this waited. Then use that connection.
		return Options::update_tokens( $id, $tokens ) ? (string) $tokens['access_token'] : self::bearer();
	}

	/**
	 * The error when Podgagement no longer accepts this site.
	 */
	private static function rejected() {
		return new WP_Error( 'podgagement_unauthorized', __( 'Podgagement no longer accepts this site’s connection. Connect again in Podgagement > Settings.', 'podgagement' ), array( 'status' => 502 ) );
	}

	/**
	 * Revoke the stored connection's grant, if it came from OAuth. Never fails:
	 * the site forgets the tokens either way.
	 */
	public static function revoke() {
		$connection = Options::connection();
		$refresh    = Options::refresh_token();
		$client     = self::connected_client();
		if ( ! isset( $connection['source'] ) || 'oauth' !== $connection['source'] || '' === $refresh || ! $client || empty( $client['endpoints']['revocation_endpoint'] ) ) {
			return;
		}
		self::send(
			'POST',
			$client['endpoints']['revocation_endpoint'],
			array(
				'client' => $client,
				'form'   => array(
					'token'           => $refresh,
					'token_type_hint' => 'refresh_token',
				),
			)
		);
	}

	/**
	 * Call the token endpoint.
	 *
	 * @param array $client From client().
	 * @param array $form   Form fields.
	 * @return array|WP_Error
	 */
	private static function token( array $client, array $form ) {
		$tokens = self::send(
			'POST',
			$client['endpoints']['token_endpoint'],
			array(
				'client' => $client,
				'form'   => $form,
			)
		);
		if ( ! is_wp_error( $tokens ) && ( empty( $tokens['access_token'] ) || ! isset( $tokens['token_type'] ) || 'bearer' !== strtolower( $tokens['token_type'] ) ) ) {
			return new WP_Error( 'podgagement_oauth_response', __( 'Podgagement didn’t answer as expected. Try again later.', 'podgagement' ) );
		}
		return $tokens;
	}

	/**
	 * Send a request to an OAuth endpoint. These answer plain JSON, and errors
	 * as { error, error_description }.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    Full URL.
	 * @param array  $args   Optional "json" or "form" body, and "client" to authenticate as.
	 * @return array|WP_Error
	 */
	private static function send( $method, $url, array $args = array() ) {
		$request = array(
			'method'      => $method,
			'timeout'     => is_admin() || wp_doing_cron() || wp_is_serving_rest_request() ? 15 : 5,
			'redirection' => 0,
			'user-agent'  => 'Podgagement-WordPress/' . ( defined( 'PODGAGEMENT_VERSION' ) ? PODGAGEMENT_VERSION : '' ),
			'headers'     => array( 'Accept' => 'application/json' ),
		);
		if ( isset( $args['client'] ) ) {
			// RFC 6749 section 2.3.1: form-encode both parts first, so "+" for spaces.
			$credentials                         = urlencode( $args['client']['client_id'] ) . ':' . urlencode( $args['client']['client_secret'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode -- The standard asks for form encoding.
			$request['headers']['Authorization'] = 'Basic ' . base64_encode( $credentials ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
		}
		if ( isset( $args['json'] ) ) {
			$request['headers']['Content-Type'] = 'application/json';
			$request['body']                    = wp_json_encode( $args['json'] );
		} elseif ( isset( $args['form'] ) ) {
			$request['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			$request['body']                    = http_build_query( $args['form'], '', '&' );
		}

		$response = wp_remote_request( $url, $request );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'podgagement_unreachable',
				/* translators: %s: technical error message. */
				sprintf( __( 'Your site couldn’t reach Podgagement: %s', 'podgagement' ), $response->get_error_message() ),
				array( 'status' => 502 )
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 ) {
			return is_array( $body ) ? $body : array();
		}
		$error = isset( $body['error'] ) && is_string( $body['error'] ) ? sanitize_key( $body['error'] ) : 'http_' . $status;
		return new WP_Error(
			'podgagement_oauth_' . $error,
			isset( $body['error_description'] ) ? sanitize_text_field( $body['error_description'] ) : __( 'Podgagement didn’t answer as expected. Try again later.', 'podgagement' ),
			array( 'status' => 502 )
		);
	}
}
