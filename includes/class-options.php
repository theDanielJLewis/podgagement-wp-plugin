<?php
/**
 * Settings, and the stored API key or OAuth tokens.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's options.
 */
class Options {

	const SETTINGS   = 'podgagement_settings';
	const CONNECTION = 'podgagement_connection';

	/**
	 * The Podgagement app this site talks to, without a trailing slash.
	 *
	 * Define PODGAGEMENT_APP_URL in wp-config.php to use another one, such as a
	 * staging server.
	 */
	public static function app_url() {
		$url = defined( 'PODGAGEMENT_APP_URL' ) && PODGAGEMENT_APP_URL ? PODGAGEMENT_APP_URL : 'https://app.podgagement.com';
		return untrailingslashit( $url );
	}

	/**
	 * Settings with defaults filled in.
	 *
	 * @return array{podcasts: string[], default_podcast: string, load: string, placements: array[]}
	 */
	public static function settings() {
		$saved    = get_option( self::SETTINGS, array() );
		$settings = array_merge(
			array(
				'podcasts'        => array(),
				'default_podcast' => '',
				'load'            => 'everywhere',
				'placements'      => array(),
			),
			is_array( $saved ) ? $saved : array()
		);
		// Lists stay lists, even if something else changed the option.
		foreach ( array( 'podcasts', 'placements' ) as $list ) {
			$settings[ $list ] = is_array( $settings[ $list ] ) ? array_values( $settings[ $list ] ) : array();
		}
		return $settings;
	}

	/**
	 * Save some settings, cleaning them first.
	 *
	 * @param array $changes Settings to change.
	 * @return array All settings.
	 */
	public static function update_settings( array $changes ) {
		$settings = self::settings();

		if ( isset( $changes['podcasts'] ) ) {
			$settings['podcasts'] = array_values( array_unique( array_filter( array_map( array( Plugin::class, 'clean_id' ), (array) $changes['podcasts'] ) ) ) );
		}
		if ( isset( $changes['default_podcast'] ) ) {
			$settings['default_podcast'] = Plugin::clean_id( $changes['default_podcast'] );
		}
		if ( isset( $changes['load'] ) ) {
			$settings['load'] = 'needed' === $changes['load'] ? 'needed' : 'everywhere';
		}
		if ( isset( $changes['placements'] ) ) {
			$settings['placements'] = array_values( array_filter( array_map( array( Placements::class, 'sanitize' ), (array) $changes['placements'] ) ) );
		}
		if ( ! in_array( $settings['default_podcast'], $settings['podcasts'], true ) ) {
			$settings['default_podcast'] = $settings['podcasts'] ? $settings['podcasts'][0] : '';
		}

		update_option( self::SETTINGS, $settings );
		return $settings;
	}

	/**
	 * The podcast to use when a block or shortcode doesn't name one, or the one
	 * it names if this site may show it.
	 *
	 * @param string $podcast_id Requested podcast ID.
	 * @return string Podcast ID, or an empty string.
	 */
	public static function resolve_podcast( $podcast_id = '' ) {
		$settings = self::settings();
		if ( '' === (string) $podcast_id ) {
			return $settings['default_podcast'];
		}
		$podcast_id = Plugin::clean_id( $podcast_id );
		return in_array( $podcast_id, $settings['podcasts'], true ) ? $podcast_id : '';
	}

	/**
	 * Whether the key comes from wp-config.php rather than the database.
	 */
	public static function has_constant_key() {
		return defined( 'PODGAGEMENT_API_KEY' ) && is_string( PODGAGEMENT_API_KEY ) && '' !== PODGAGEMENT_API_KEY;
	}

	/**
	 * The API key, or an empty string.
	 */
	public static function api_key() {
		if ( self::has_constant_key() ) {
			return PODGAGEMENT_API_KEY;
		}
		$connection = self::connection();
		return empty( $connection['key'] ) ? '' : self::decrypt( $connection['key'] );
	}

	/**
	 * The OAuth refresh token, or an empty string.
	 */
	public static function refresh_token() {
		$connection = self::connection();
		return empty( $connection['refresh'] ) ? '' : self::decrypt( $connection['refresh'] );
	}

	/**
	 * Whether there's a usable key or refresh token.
	 */
	public static function is_connected() {
		return '' !== self::api_key() || '' !== self::refresh_token();
	}

	/**
	 * Details about the stored connection.
	 *
	 * @return array
	 */
	public static function connection() {
		$connection = get_option( self::CONNECTION, array() );
		return is_array( $connection ) ? $connection : array();
	}

	/**
	 * Identifies the stored connection. Reconnecting makes a new one, even for the
	 * same account.
	 */
	public static function connection_id() {
		$connection = self::connection();
		return isset( $connection['id'] ) ? $connection['id'] : '';
	}

	/**
	 * Store a pasted key.
	 *
	 * @param string $key     The API key.
	 * @param array  $details account, can_write.
	 */
	public static function save_connection( $key, array $details ) {
		$details['id']           = wp_generate_uuid4();
		$details['key']          = self::encrypt( $key );
		$details['hint']         = substr( $key, 0, 10 ) . '…';
		$details['connected_at'] = time();
		$details['source']       = 'key';
		update_option( self::CONNECTION, $details, false );
	}

	/**
	 * Store tokens from an OAuth approval.
	 *
	 * @param array $tokens  The token response.
	 * @param array $client  The registration they were approved for, from OAuth::client().
	 * @param array $details account.
	 */
	public static function save_oauth( array $tokens, array $client, array $details ) {
		$details['id']           = wp_generate_uuid4();
		$details['source']       = 'oauth';
		$details['client']       = array_merge( $client, array( 'client_secret' => self::encrypt( $client['client_secret'] ) ) );
		$details['connected_at'] = time();
		update_option( self::CONNECTION, array_merge( $details, self::token_fields( $tokens ) ), false );
	}

	/**
	 * Store a new access token, and the refresh token if Podgagement sent one.
	 *
	 * @param string $id     The connection that asked for them, from connection_id().
	 * @param array  $tokens The token response.
	 * @return bool False if that connection was replaced or removed in the meantime.
	 */
	public static function update_tokens( $id, array $tokens ) {
		return self::change_connection( $id, array( 'invalid' => false ) + self::token_fields( $tokens ) );
	}

	/**
	 * A token response as it's stored.
	 *
	 * @param array $tokens The token response.
	 */
	private static function token_fields( array $tokens ) {
		$fields = array(
			'access'  => self::encrypt( (string) $tokens['access_token'] ),
			'expires' => time() + ( empty( $tokens['expires_in'] ) ? HOUR_IN_SECONDS : max( 60, (int) $tokens['expires_in'] ) ),
		);
		if ( ! empty( $tokens['refresh_token'] ) ) {
			$fields['refresh'] = self::encrypt( (string) $tokens['refresh_token'] );
		}
		return $fields;
	}

	/**
	 * Record whether Podgagement still accepts a connection.
	 *
	 * @param string $id      The connection that was used, from connection_id().
	 * @param bool   $invalid True when it was refused.
	 * @return bool False if that connection was replaced or removed in the meantime.
	 */
	public static function mark_invalid( $id, $invalid ) {
		$connection = self::connection();
		if ( self::connection_id() === $id && ! empty( $connection['invalid'] ) === $invalid ) {
			return true;
		}
		return self::change_connection( $id, array( 'invalid' => $invalid ) );
	}

	/**
	 * Change the stored connection, unless someone reconnected or disconnected
	 * while this request waited for Podgagement.
	 *
	 * @param string $id      The connection to change.
	 * @param array  $changes New values.
	 * @return bool Whether it's still the stored connection.
	 */
	private static function change_connection( $id, array $changes ) {
		// WordPress remembers options for the whole request, so read it again.
		wp_cache_delete( self::CONNECTION, 'options' );
		$connection = self::connection();
		if ( ! $connection || self::connection_id() !== $id ) {
			return false;
		}
		$connection = array_merge( $connection, $changes );
		if ( empty( $connection['invalid'] ) ) {
			unset( $connection['invalid'] );
		}
		update_option( self::CONNECTION, $connection, false );
		return true;
	}

	/**
	 * Forget the key.
	 */
	public static function delete_connection() {
		delete_option( self::CONNECTION );
	}

	/**
	 * A secret for this site's stored key and tokens, from the salts in wp-config.php. A copy
	 * of the database alone isn't enough to read the key.
	 */
	private static function secret() {
		return hash( 'sha256', 'podgagement' . wp_salt( 'auth' ), true );
	}

	/**
	 * Encrypt a value for storage.
	 *
	 * @param string $value Plain text.
	 */
	public static function encrypt( $value ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary data in a text column.
		return base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, self::secret() ) );
	}

	/**
	 * Decrypt a stored value. Returns an empty string if the salts have changed.
	 *
	 * @param string $stored Stored value.
	 */
	public static function decrypt( $stored ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary data in a text column.
		$raw = base64_decode( (string) $stored, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::secret()
		);
		return false === $plain ? '' : $plain;
	}
}
