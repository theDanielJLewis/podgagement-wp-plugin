<?php
/**
 * Cached data from Podgagement.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the site shows from the API goes through here. Visitors get the last
 * good copy right away, and a background job fetches a newer one when it's stale,
 * so Podgagement being slow or down doesn't affect the site.
 */
class Repository {

	const REFRESH_HOOK = 'podgagement_refresh';
	const VERSION      = 'podgagement_cache_version';
	const KEEP         = 30 * DAY_IN_SECONDS;
	const RETRY        = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long each kind of data counts as fresh.
	 */
	const FRESH = array(
		'podcasts' => HOUR_IN_SECONDS,
		'widgets'  => HOUR_IN_SECONDS,
		'widget'   => DAY_IN_SECONDS,
		'pages'    => 12 * HOUR_IN_SECONDS,
		'reviews'  => HOUR_IN_SECONDS,
		'review'   => 12 * HOUR_IN_SECONDS,
	);

	/**
	 * Register the background refresh.
	 */
	public static function init() {
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'refresh' ), 10, 2 );
	}

	/**
	 * Every podcast the key can reach.
	 *
	 * @param bool $fresh Skip the saved copy.
	 * @return array|WP_Error
	 */
	public static function podcasts( $fresh = false ) {
		return self::read( 'podcasts', array(), $fresh );
	}

	/**
	 * The podcasts turned on for this site, in the order chosen.
	 *
	 * @return array
	 */
	public static function site_podcasts() {
		$podcasts = self::podcasts();
		if ( is_wp_error( $podcasts ) ) {
			return array();
		}
		$by_id = array_column( $podcasts, null, 'id' );
		$site  = array();
		foreach ( Options::settings()['podcasts'] as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$site[] = $by_id[ $id ];
			}
		}
		return $site;
	}

	/**
	 * One of this site's podcasts.
	 *
	 * @param string $podcast_id Podcast ID, or empty for the default.
	 * @return array|null
	 */
	public static function podcast( $podcast_id = '' ) {
		$podcast_id = Options::resolve_podcast( $podcast_id );
		foreach ( self::site_podcasts() as $podcast ) {
			if ( $podcast['id'] === $podcast_id ) {
				return $podcast;
			}
		}
		return null;
	}

	/**
	 * A podcast's saved widgets.
	 *
	 * @param string $podcast_id Podcast ID.
	 * @param bool   $fresh      Skip the saved copy.
	 * @return array|WP_Error
	 */
	public static function widgets( $podcast_id, $fresh = false ) {
		return self::read_podcast( 'widgets', $podcast_id, array(), $fresh );
	}

	/**
	 * Any saved widget, by its ID.
	 *
	 * @param string $widget_id Widget ID.
	 * @return array|WP_Error "id", "podcast", "type", "mode", and "label".
	 */
	public static function widget( $widget_id ) {
		return self::read( 'widget', array( 'id' => $widget_id ) );
	}

	/**
	 * A podcast's public pages (Love, Follow, Feedback, and Sponsor).
	 *
	 * @param string $podcast_id Podcast ID.
	 * @return array|WP_Error
	 */
	public static function pages( $podcast_id ) {
		return self::read_podcast( 'pages', $podcast_id );
	}

	/**
	 * Reviews matching some filters.
	 *
	 * @param string $podcast_id Podcast ID.
	 * @param array  $filters    list_reviews query values.
	 * @return array|WP_Error
	 */
	public static function reviews( $podcast_id, array $filters ) {
		ksort( $filters );
		return self::read_podcast( 'reviews', $podcast_id, $filters );
	}

	/**
	 * One review.
	 *
	 * @param string $podcast_id Podcast ID.
	 * @param string $review_id  Review ID.
	 * @return array|WP_Error
	 */
	public static function review( $podcast_id, $review_id ) {
		return self::read_podcast( 'review', $podcast_id, array( 'id' => $review_id ) );
	}

	/**
	 * Drop every saved copy.
	 */
	public static function flush() {
		update_option( self::VERSION, time() . wp_rand( 100, 999 ) );
		delete_transient( Client::PAUSE );
	}

	/**
	 * Read something about one of this site's podcasts.
	 *
	 * @param string $what       Kind of data.
	 * @param string $podcast_id Podcast ID, or empty for the default.
	 * @param array  $args       Other arguments.
	 * @param bool   $fresh      Skip the saved copy.
	 * @return array|WP_Error
	 */
	private static function read_podcast( $what, $podcast_id, array $args = array(), $fresh = false ) {
		$resolved = Options::resolve_podcast( $podcast_id );
		if ( '' === $resolved ) {
			return new WP_Error( 'podgagement_podcast_off', __( 'That podcast isn’t turned on for this site. Choose podcasts in Podgagement → Settings.', 'podgagement' ), array( 'status' => 404 ) );
		}
		$args['podcast'] = $resolved;
		return self::read( $what, $args, $fresh );
	}

	/**
	 * Read from the cache, fetching when there's nothing saved.
	 *
	 * @param string $what  Kind of data.
	 * @param array  $args  Arguments.
	 * @param bool   $fresh Skip the saved copy.
	 * @return array|WP_Error
	 */
	private static function read( $what, array $args, $fresh = false ) {
		$saved = get_transient( self::cache_key( $what, $args ) );
		$saved = is_array( $saved ) ? $saved : null;

		if ( $saved && ! $fresh && $saved['until'] > time() ) {
			return isset( $saved['error'] ) ? new WP_Error( $saved['error'][0], $saved['error'][1], array( 'status' => $saved['error'][2] ) ) : $saved['data'];
		}
		// Editors asked for this, so wait for the newest. Visitors don't wait.
		if ( $saved && isset( $saved['data'] ) && ! $fresh && ! wp_is_serving_rest_request() ) {
			if ( ! wp_next_scheduled( self::REFRESH_HOOK, array( $what, $args ) ) ) {
				wp_schedule_single_event( time(), self::REFRESH_HOOK, array( $what, $args ) );
			}
			return $saved['data'];
		}

		$result = self::refresh( $what, $args );
		if ( is_wp_error( $result ) && ! $fresh && isset( $saved['data'] ) && ! self::is_gone( $result ) ) {
			return $saved['data'];
		}
		return $result;
	}

	/**
	 * Fetch something and save it.
	 *
	 * @param string $what Kind of data.
	 * @param array  $args Arguments.
	 * @return array|WP_Error
	 */
	public static function refresh( $what, $args ) {
		$key    = self::cache_key( $what, $args );
		$result = self::fetch( $what, $args );
		if ( ! is_wp_error( $result ) ) {
			set_transient(
				$key,
				array(
					'until' => time() + self::FRESH[ $what ],
					'data'  => $result,
				),
				self::KEEP
			);
			return $result;
		}

		// Remember failures briefly, so a busy page doesn't retry on every visit.
		// Keep showing the last good copy, unless the thing itself was deleted.
		$saved = get_transient( $key );
		$entry = isset( $saved['data'] ) && ! self::is_gone( $result )
			? array( 'data' => $saved['data'] )
			: array(
				'error' => array( $result->get_error_code(), $result->get_error_message(), $result->get_error_data()['status'] ),
			);

		$entry['until'] = time() + self::RETRY;
		set_transient( $key, $entry, isset( $entry['data'] ) ? self::KEEP : self::RETRY );
		return $result;
	}

	/**
	 * Whether an error means the thing no longer exists.
	 *
	 * @param WP_Error $error The error.
	 */
	private static function is_gone( WP_Error $error ) {
		return 'podgagement_not_found' === $error->get_error_code();
	}

	/**
	 * Call the API.
	 *
	 * @param string $what Kind of data.
	 * @param array  $args Arguments.
	 * @return array|WP_Error
	 */
	private static function fetch( $what, array $args ) {
		$podcast = isset( $args['podcast'] ) ? '/podcasts/' . $args['podcast'] : '';
		unset( $args['podcast'] );
		switch ( $what ) {
			case 'podcasts':
				$data = Client::get( '/podcasts' );
				return is_wp_error( $data ) ? $data : array_map( array( __CLASS__, 'trim_podcast' ), $data['podcasts'] );
			case 'widgets':
				$data = Client::get( $podcast . '/widgets' );
				return is_wp_error( $data ) ? $data : array_map( array( __CLASS__, 'trim_widget' ), $data['widgets'] );
			case 'widget':
				$data = Client::public_widget( $args['id'] );
				// It comes with everything it shows, so keep only what placing it takes.
				return is_wp_error( $data ) ? $data : array_intersect_key(
					self::trim_widget( array_merge( array( 'podcastId' => '' ), $data, array( 'id' => $args['id'] ) ) ),
					array_flip( array( 'id', 'podcast', 'type', 'mode', 'label' ) )
				);
			case 'pages':
				$data = Client::get( $podcast . '/landing-pages' );
				return is_wp_error( $data ) ? $data : self::trim_pages( $data );
			case 'reviews':
				return Client::get( $podcast . '/reviews', $args );
			case 'review':
				return Client::get( $podcast . '/reviews/' . $args['id'] );
		}
		return new WP_Error( 'podgagement_unknown', 'Unknown data.', array( 'status' => 500 ) );
	}

	/**
	 * The parts of a podcast this plugin uses.
	 *
	 * @param array $podcast From list_podcasts.
	 */
	private static function trim_podcast( array $podcast ) {
		return array(
			'id'      => $podcast['id'],
			'title'   => $podcast['title'],
			'artwork' => isset( $podcast['artworkUrl'] ) ? $podcast['artworkUrl'] : '',
			'status'  => isset( $podcast['status'] ) ? $podcast['status'] : '',
			'stats'   => isset( $podcast['engagementStats'] ) ? $podcast['engagementStats'] : array(),
		);
	}

	/**
	 * The parts of a widget this plugin uses.
	 *
	 * @param array $widget From list_widgets.
	 */
	private static function trim_widget( array $widget ) {
		$display = isset( $widget[ $widget['type'] ] ) && is_array( $widget[ $widget['type'] ] ) ? $widget[ $widget['type'] ] : array();
		return array(
			'id'          => $widget['id'],
			'podcast'     => $widget['podcastId'],
			'type'        => $widget['type'],
			'title'       => isset( $widget['title'] ) ? $widget['title'] : '',
			'description' => isset( $widget['description'] ) ? $widget['description'] : '',
			'mode'        => isset( $display['mode'] ) ? $display['mode'] : '',
			'label'       => isset( $display['label'] ) ? $display['label'] : '',
			'template'    => isset( $display['template'] ) ? $display['template'] : '',
			'embed'       => isset( $widget['embed']['widgetCode'] ) ? $widget['embed']['widgetCode'] : '',
		);
	}

	/**
	 * URLs of the public pages visitors can open.
	 *
	 * @param array $pages From get_landing_pages.
	 * @return array<string, string>
	 */
	private static function trim_pages( array $pages ) {
		$urls = array();
		foreach ( array( 'love', 'follow', 'feedback', 'sponsor' ) as $page ) {
			$details = isset( $pages[ $page ] ) ? $pages[ $page ] : array();
			$open    = ! isset( $details['available'] ) || $details['available'];
			if ( 'sponsor' === $page ) {
				$open = $open && ! empty( $details['opensForEveryone'] );
			}
			if ( $open && ! empty( $details['url'] ) ) {
				$urls[ $page ] = $details['url'];
			}
		}
		return $urls;
	}

	/**
	 * The transient name for some data.
	 *
	 * @param string $what Kind of data.
	 * @param array  $args Arguments.
	 */
	private static function cache_key( $what, array $args ) {
		return 'podgagement_' . md5( wp_json_encode( array( $what, $args, get_option( self::VERSION, 0 ), PODGAGEMENT_VERSION ) ) );
	}
}
