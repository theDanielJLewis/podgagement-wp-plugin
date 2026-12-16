<?php
/**
 * REST routes for the plugin's own screens and the block editor.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * These stand between the browser and Podgagement, so the API key never leaves
 * the server. Authors can read; only administrators can change the connection.
 */
class Rest {

	const ROUTE_NAMESPACE = 'podgagement/v1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register routes.
	 */
	public static function register() {
		$can_manage = static function () {
			return current_user_can( 'manage_options' );
		};
		$can_edit   = static function () {
			return current_user_can( 'edit_posts' );
		};
		$podcast    = array(
			'type'    => 'string',
			'default' => '',
			'pattern' => '^([a-f0-9]{24})?$',
		);

		$route = static function ( $method, $callback, $permission, $args = array() ) {
			return array(
				'methods'             => $method,
				'callback'            => array( self::class, $callback ),
				'permission_callback' => $permission,
				'args'                => $args,
			);
		};

		register_rest_route( self::ROUTE_NAMESPACE, '/settings', array(
			$route( WP_REST_Server::READABLE, 'get_settings', $can_manage ),
			$route( WP_REST_Server::CREATABLE, 'save_settings', $can_manage, array(
				'podcasts'        => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'default_podcast' => array( 'type' => 'string' ),
				'load'            => array( 'type' => 'string', 'enum' => array( 'everywhere', 'needed' ) ),
				'placements'      => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
			) ),
		) );
		register_rest_route( self::ROUTE_NAMESPACE, '/connection', array(
			$route( WP_REST_Server::CREATABLE, 'connect', $can_manage, array(
				'key' => array( 'type' => 'string', 'required' => true ),
			) ),
			$route( WP_REST_Server::DELETABLE, 'disconnect', $can_manage ),
		) );
		register_rest_route( self::ROUTE_NAMESPACE, '/refresh', $route( WP_REST_Server::CREATABLE, 'refresh', $can_edit ) );
		register_rest_route( self::ROUTE_NAMESPACE, '/widgets', $route( WP_REST_Server::READABLE, 'widgets', $can_edit, array(
			'podcast' => $podcast,
			'fresh'   => array( 'type' => 'boolean', 'default' => false ),
		) ) );
		register_rest_route( self::ROUTE_NAMESPACE, '/pages', $route( WP_REST_Server::READABLE, 'pages', $can_edit, array( 'podcast' => $podcast ) ) );
		register_rest_route( self::ROUTE_NAMESPACE, '/reviews', $route( WP_REST_Server::READABLE, 'reviews', $can_edit, array(
			'podcast'  => $podcast,
			'search'   => array( 'type' => 'string', 'default' => '', 'maxLength' => 200 ),
			'rating'   => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 5 ),
			'platform' => array( 'type' => 'string', 'default' => '' ),
			'tag'      => array( 'type' => 'string', 'default' => '' ),
			'written'  => array( 'type' => 'boolean', 'default' => true ),
			'sort'     => array( 'type' => 'string', 'default' => 'newest', 'enum' => array( 'newest', 'highest' ) ),
			'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
			'cursor'   => array( 'type' => 'string', 'default' => '', 'maxLength' => 500 ),
		) ) );
		register_rest_route( self::ROUTE_NAMESPACE, '/reviews/(?P<id>[a-f0-9]{24})', $route( WP_REST_Server::READABLE, 'review', $can_edit, array(
			'podcast' => $podcast,
		) ) );
		register_rest_route( self::ROUTE_NAMESPACE, '/shortcodes/(?P<tag>podgagement_[a-z]+)/(?P<example>\d+)', $route( WP_REST_Server::READABLE, 'example', $can_edit, array(
			'example' => array( 'type' => 'integer' ),
			'podcast' => $podcast,
		) ) );
	}

	/**
	 * A shortcode example, filled in and ready to copy.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function example( WP_REST_Request $request ) {
		return Shortcode_Example::get( $request['tag'], $request['example'], $request['podcast'] );
	}

	/**
	 * Everything the settings screen shows.
	 */
	public static function get_settings() {
		$connection = Options::connection();
		$connected  = Options::is_connected();
		$podcasts   = $connected ? Repository::podcasts() : array();
		$settings   = Options::settings();
		foreach ( $settings['placements'] as $index => $placement ) {
			$settings['placements'][ $index ]['picture'] = Pictures::widget( $placement );
		}
		return array(
			'connected'  => $connected,
			'connection' => array(
				'source'     => Options::has_constant_key() ? 'constant' : ( isset( $connection['source'] ) ? $connection['source'] : '' ),
				'account'    => isset( $connection['account'] ) ? $connection['account'] : '',
				'hint'       => Options::has_constant_key() ? '' : ( isset( $connection['hint'] ) ? $connection['hint'] : '' ),
				'canWrite'   => ! empty( $connection['can_write'] ),
				'invalid'    => ! empty( $connection['invalid'] ),
				// A key is saved but can't be read, which happens when wp-config.php's salts change.
				'unreadable' => ! $connected && ( ! empty( $connection['key'] ) || ! empty( $connection['refresh'] ) ),
			),
			'connectUrl' => Options::has_constant_key() ? '' : html_entity_decode( wp_nonce_url( admin_url( 'admin-post.php?action=podgagement_connect' ), 'podgagement_connect' ) ),
			'podcasts'   => is_wp_error( $podcasts ) ? array() : $podcasts,
			'error'      => is_wp_error( $podcasts ) ? $podcasts->get_error_message() : '',
			'settings'   => $settings,
			'postTypes'  => self::post_types(),
		);
	}

	/**
	 * Public post types, for automatic placements.
	 */
	private static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array(
					'name'  => $type->name,
					'label' => $type->labels->name,
				);
			}
		}
		return $types;
	}

	/**
	 * Save settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function save_settings( WP_REST_Request $request ) {
		Options::update_settings( array_intersect_key( $request->get_params(), array_flip( array( 'podcasts', 'default_podcast', 'load', 'placements' ) ) ) );
		return self::get_settings();
	}

	/**
	 * Connect with a pasted key.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function connect( WP_REST_Request $request ) {
		if ( Options::has_constant_key() ) {
			return new WP_Error( 'podgagement_constant', __( 'This site’s key is set in wp-config.php.', 'podgagement' ), array( 'status' => 409 ) );
		}
		$result = Connect::use_key( $request['key'] );
		return is_wp_error( $result ) ? $result : self::get_settings();
	}

	/**
	 * Disconnect.
	 */
	public static function disconnect() {
		Connect::disconnect();
		return self::get_settings();
	}

	/**
	 * Drop saved copies and load the podcasts again.
	 */
	public static function refresh() {
		Repository::flush();
		$podcasts = Repository::podcasts( true );
		return is_wp_error( $podcasts ) ? $podcasts : array( 'refreshed' => true );
	}

	/**
	 * A podcast's saved widgets, each with its shortcode and picture.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function widgets( WP_REST_Request $request ) {
		$widgets = Repository::widgets( $request['podcast'], $request['fresh'] );
		if ( is_wp_error( $widgets ) ) {
			return $widgets;
		}
		return array_map(
			static function ( $widget ) {
				$widget['shortcode'] = Shortcodes::for_widget( $widget['id'] );
				$widget['picture']   = Pictures::widget( $widget );
				return $widget;
			},
			$widgets
		);
	}

	/**
	 * The public pages a podcast has open, with their addresses.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function pages( WP_REST_Request $request ) {
		$pages = Repository::pages( $request['podcast'] );
		return is_wp_error( $pages ) ? $pages : (object) $pages;
	}

	/**
	 * Search a podcast's reviews. Not cached: someone is looking for something.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function reviews( WP_REST_Request $request ) {
		$podcast_id = Options::resolve_podcast( $request['podcast'] );
		if ( '' === $podcast_id ) {
			return new WP_Error( 'podgagement_podcast_off', __( 'That podcast isn’t turned on for this site.', 'podgagement' ), array( 'status' => 404 ) );
		}
		$data = Client::get(
			"/podcasts/{$podcast_id}/reviews",
			array_filter(
				array(
					'search'      => $request['search'],
					'rating'      => $request['rating'] ? array( $request['rating'] ) : array(),
					'platform'    => sanitize_key( $request['platform'] ),
					'tags'        => sanitize_key( $request['tag'] ),
					'writtenOnly' => $request['written'],
					'sortBy'      => 'highest' === $request['sort'] ? 'rating' : 'date',
					'limit'       => $request['per_page'],
					'cursor'      => $request['cursor'],
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			'reviews' => array_map(
				static function ( $review ) use ( $podcast_id ) {
					return Reviews::for_admin( $review, $podcast_id );
				},
				$data['reviews']
			),
			'total'   => isset( $data['page']['total'] ) ? $data['page']['total'] : 0,
			'cursor'  => isset( $data['page']['nextCursor'] ) ? $data['page']['nextCursor'] : '',
		);
	}

	/**
	 * One review.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function review( WP_REST_Request $request ) {
		$review = Repository::review( $request['podcast'], $request['id'] );
		return is_wp_error( $review ) ? $review : Reviews::for_admin( $review, Options::resolve_podcast( $request['podcast'] ) );
	}
}
