<?php
/**
 * Widgets added to many pages at once.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Automatic placements: a saved widget, where it goes on the page, and which
 * pages get it. A site with several podcasts can give each category its own.
 */
class Placements {

	/**
	 * Register hooks.
	 */
	public static function init() {
		// After shortcodes and automatic paragraphs, so neither changes the markup.
		add_filter( 'the_content', array( __CLASS__, 'add_to_content' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'add_to_footer' ), 5 );
	}

	/**
	 * Clean one placement.
	 *
	 * @param mixed $placement From the settings screen.
	 * @return array|null The placement, or null if it can't be used.
	 */
	public static function sanitize( $placement ) {
		if ( ! is_array( $placement ) ) {
			return null;
		}
		$text = static function ( $key ) use ( $placement ) {
			return isset( $placement[ $key ] ) && is_scalar( $placement[ $key ] ) ? sanitize_text_field( $placement[ $key ] ) : '';
		};

		$id    = Plugin::clean_id( $text( 'id' ) );
		$type  = $text( 'type' );
		$scope = $text( 'scope' );
		if ( '' === $id || ! isset( Embeds::CLASSES[ $type ] ) || ! preg_match( '/^(all|front|type:[\w-]+|term:\d+)$/', $scope ) ) {
			return null;
		}
		$mode     = in_array( $text( 'mode' ), array( 'inline', 'floating', 'button', 'link' ), true ) ? $text( 'mode' ) : '';
		$position = in_array( $text( 'position' ), array( 'before', 'after', 'footer' ), true ) ? $text( 'position' ) : 'after';
		return array(
			'id'         => $id,
			'type'       => $type,
			'mode'       => $mode,
			// Only for its picture in Settings.
			'template'   => sanitize_key( $text( 'template' ) ),
			'podcast'    => Plugin::clean_id( $text( 'podcast' ) ),
			'label'      => $text( 'label' ),
			'title'      => $text( 'title' ),
			// A floating button isn't part of the content.
			'position'   => 'floating' === $mode ? 'footer' : $position,
			'scope'      => $scope,
			'scopeLabel' => $text( 'scopeLabel' ),
		);
	}

	/**
	 * Whether a placement applies to the page being shown.
	 *
	 * @param string $scope "all", "front", "type:post", or "term:12".
	 */
	private static function matches( $scope ) {
		if ( 'all' === $scope ) {
			return true;
		}
		if ( 'front' === $scope ) {
			return is_front_page();
		}
		list( $kind, $value ) = explode( ':', $scope, 2 );
		if ( 'type' === $kind ) {
			return is_singular( $value );
		}
		$term = get_term( (int) $value );
		if ( ! $term || is_wp_error( $term ) ) {
			return false;
		}
		$queried = get_queried_object();
		return ( $queried instanceof \WP_Term && $queried->term_id === $term->term_id )
			|| ( is_singular() && has_term( $term->term_id, $term->taxonomy, get_queried_object_id() ) );
	}

	/**
	 * The HTML for every placement at a position on this page.
	 *
	 * @param string $position before, after, or footer.
	 */
	private static function html( $position ) {
		$html = '';
		foreach ( Options::settings()['placements'] as $placement ) {
			if ( $placement['position'] === $position && self::matches( $placement['scope'] ) ) {
				$html .= Embeds::placement( $placement );
			}
		}
		return $html;
	}

	/**
	 * Add placements around a post's content.
	 *
	 * @param string $content Post content.
	 */
	public static function add_to_content( $content ) {
		// Only the page's own content: not excerpts, query loops, or feeds.
		if ( ! is_singular() || is_feed() || doing_filter( 'get_the_excerpt' ) || get_the_ID() !== get_queried_object_id() || post_password_required() ) {
			return $content;
		}
		return self::html( 'before' ) . $content . self::html( 'after' );
	}

	/**
	 * Add floating buttons and other end-of-page placements.
	 */
	public static function add_to_footer() {
		echo self::html( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Embeds::placement().
	}
}
