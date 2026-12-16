<?php
/**
 * Talks to the Podgagement API (v3).
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client. Errors come back as WP_Error with the API's code and message.
 */
class Client {

	const PAUSE = 'podgagement_api_pause';

	/**
	 * Call the API with the site's key.
	 *
	 * @param string $path  Path under /api/v3, such as "/podcasts".
	 * @param array  $query Query values; lists are sent comma-separated.
	 * @return array|WP_Error The response's data.
	 */
	public static function get( $path, array $query = array() ) {
		if ( get_transient( self::PAUSE ) ) {
			return new WP_Error( 'podgagement_rate_limited', __( 'Podgagement is limiting requests from this site. Try again in a minute.', 'podgagement' ), array( 'status' => 429 ) );
		}
		$bearer = OAuth::bearer();
		// Reconnecting while this waits for an answer mustn't blame the new connection.
		$id     = Options::connection_id();
		$result = self::send_with( $bearer, $path, $query );
		// An access token can stop working before it expires, such as after a
		// server change. Refresh it once and try again.
		if ( is_wp_error( $result ) && 'podgagement_unauthorized' === $result->get_error_code() && 'oauth' === self::source() ) {
			$bearer = OAuth::bearer( true );
			$id     = Options::connection_id();
			$result = self::send_with( $bearer, $path, $query );
		}
		if ( is_wp_error( $result ) ) {
			if ( 'podgagement_unauthorized' === $result->get_error_code() ) {
				Options::mark_invalid( $id, true );
			}
		} else {
			Options::mark_invalid( $id, false );
		}
		return $result;
	}

	/**
	 * Where the stored credentials came from: "key", "oauth", or "".
	 */
	private static function source() {
		$connection = Options::connection();
		return Options::has_constant_key() || empty( $connection['source'] ) ? '' : $connection['source'];
	}

	/**
	 * Call the API with a bearer token.
	 *
	 * @param string|WP_Error $bearer From OAuth::bearer().
	 * @param string          $path   Path under /api/v3.
	 * @param array           $query  Query values.
	 * @return array|WP_Error
	 */
	private static function send_with( $bearer, $path, array $query ) {
		if ( is_wp_error( $bearer ) ) {
			return $bearer;
		}
		if ( '' === $bearer ) {
			return new WP_Error( 'podgagement_not_connected', __( 'Connect this site to Podgagement first.', 'podgagement' ), array( 'status' => 409 ) );
		}
		return self::request( 'GET', $path, array( 'query' => $query ), $bearer );
	}

	/**
	 * A saved widget, by its ID alone. This is what visitors' browsers load, so it
	 * needs no connection and works for any podcast's widget.
	 *
	 * @param string $id Widget ID.
	 * @return array|WP_Error
	 */
	public static function public_widget( $id ) {
		$response = wp_remote_get(
			Options::app_url() . '/api/v2/widgets/' . $id,
			array(
				'timeout'    => self::timeout(),
				'user-agent' => 'Podgagement-WordPress/' . PODGAGEMENT_VERSION,
			)
		);
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body     = $status ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		if ( 200 === $status && isset( $body['results'][0]['type'] ) ) {
			return $body['results'][0];
		}
		return 404 === $status
			? new WP_Error( 'podgagement_not_found', __( 'Podgagement has no widget with that ID, or its podcast can’t show it.', 'podgagement' ), array( 'status' => 404 ) )
			: new WP_Error( 'podgagement_unreachable', __( 'Podgagement didn’t answer as expected. Try again later.', 'podgagement' ), array( 'status' => 502 ) );
	}

	/**
	 * How long to wait, in seconds. A visitor may be waiting on the first load, so
	 * don't hold the page long.
	 */
	private static function timeout() {
		return is_admin() || wp_doing_cron() || wp_is_serving_rest_request() ? 15 : 5;
	}

	/**
	 * Send one request.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path under /api/v3.
	 * @param array  $args   Optional "query" and "body".
	 * @param string $key    API key, for calls that need one.
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, array $args = array(), $key = '' ) {
		$url = Options::app_url() . '/api/v3' . $path;
		if ( ! empty( $args['query'] ) ) {
			$query = array();
			foreach ( $args['query'] as $name => $value ) {
				if ( is_bool( $value ) ) {
					$value = $value ? 'true' : 'false';
				} elseif ( is_array( $value ) ) {
					$value = implode( ',', $value );
				}
				if ( null !== $value && '' !== $value ) {
					$query[ $name ] = rawurlencode( (string) $value );
				}
			}
			$url = add_query_arg( $query, $url );
		}

		$request = array(
			'method'     => $method,
			'timeout'    => self::timeout(),
			'user-agent' => 'Podgagement-WordPress/' . PODGAGEMENT_VERSION,
			'headers'    => array( 'Accept' => 'application/json' ),
		);
		if ( '' !== $key ) {
			$request['headers']['Authorization'] = 'Bearer ' . $key;
			// Never replay the key to wherever a redirect points.
			$request['redirection'] = 0;
		}
		if ( isset( $args['body'] ) ) {
			$request['headers']['Content-Type'] = 'application/json';
			$request['body']                    = wp_json_encode( $args['body'] );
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
		if ( $status >= 200 && $status < 300 && is_array( $body ) && array_key_exists( 'data', $body ) ) {
			return (array) $body['data'];
		}

		if ( 429 === $status ) {
			$wait = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			set_transient( self::PAUSE, 1, min( max( $wait, 10 ), 10 * MINUTE_IN_SECONDS ) );
		}
		$code    = isset( $body['error']['code'] ) ? sanitize_key( $body['error']['code'] ) : 'http_' . $status;
		$message = isset( $body['error']['message'] ) ? sanitize_text_field( $body['error']['message'] ) : __( 'Podgagement didn’t answer as expected. Try again later.', 'podgagement' );
		return new WP_Error(
			'podgagement_' . $code,
			$message,
			// 401 and 403 would read as problems with the WordPress login.
			array( 'status' => in_array( $status, array( 404, 429 ), true ) ? $status : 502 )
		);
	}
}
