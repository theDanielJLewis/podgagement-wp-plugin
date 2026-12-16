<?php
/**
 * Fills in the examples in Podgagement → Shortcodes.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Puts the site's own podcast, review, or widget in an example, so it works as
 * soon as it's pasted.
 */
class Shortcode_Example {

	/**
	 * One example, ready to copy.
	 *
	 * @param string $tag        Shortcode.
	 * @param int    $index      Which of its examples.
	 * @param string $podcast_id Podcast ID, or empty for the default.
	 * @return array|WP_Error "code", and "missing": whether there's no review or widget to fill it in with.
	 */
	public static function get( $tag, $index, $podcast_id = '' ) {
		$examples = array_column( Shortcode_Docs::all(), 'examples', 'tag' );
		if ( ! isset( $examples[ $tag ][ $index ] ) ) {
			return new WP_Error( 'podgagement_example', __( 'There’s no example like that.', 'podgagement' ), array( 'status' => 404 ) );
		}
		$resolved = Options::resolve_podcast( $podcast_id );
		if ( '' === $resolved ) {
			return new WP_Error( 'podgagement_podcast_off', __( 'That podcast isn’t turned on for this site.', 'podgagement' ), array( 'status' => 404 ) );
		}
		$code = $examples[ $tag ][ $index ]['code'];
		// A widget's ID is enough to find it, so those don't name a podcast.
		if ( '' !== $podcast_id && 'podgagement_widget' !== $tag ) {
			$code = preg_replace( '/\[(podgagement\w*)(?![^\]]*\spodcast=)/', '[$1 podcast="' . $podcast_id . '"', $code );
		}

		$missing = false;
		foreach ( array( 'REVIEW_ID', 'WIDGET_ID' ) as $blank ) {
			if ( false === strpos( $code, $blank ) ) {
				continue;
			}
			// Only text links have a label to change.
			$link = false !== strpos( $code, 'label=' );
			$id   = 'REVIEW_ID' === $blank ? self::newest_review( $resolved ) : self::first_widget( $resolved, $link );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			if ( '' === $id ) {
				$missing = true;
			} else {
				$code = str_replace( $blank, $id, $code );
			}
		}
		return array(
			'code'    => $code,
			'missing' => $missing,
		);
	}

	/**
	 * The newest review the first reviews example shows.
	 *
	 * @param string $podcast_id Podcast ID.
	 * @return string|WP_Error Review ID, or an empty string.
	 */
	private static function newest_review( $podcast_id ) {
		// The same request as [podgagement_reviews], so it's usually saved already.
		$found = Repository::reviews(
			$podcast_id,
			array(
				'writtenOnly' => true,
				'limit'       => 6,
				'rating'      => array( 4, 5 ),
				'sortBy'      => 'date',
			)
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return $found['reviews'] ? $found['reviews'][0]['id'] : '';
	}

	/**
	 * The first saved widget.
	 *
	 * @param string $podcast_id Podcast ID.
	 * @param bool   $link       Whether it has to be a text link.
	 * @return string|WP_Error Widget ID, or an empty string.
	 */
	private static function first_widget( $podcast_id, $link ) {
		$widgets = Repository::widgets( $podcast_id );
		if ( is_wp_error( $widgets ) ) {
			return $widgets;
		}
		foreach ( $widgets as $widget ) {
			if ( ! $link || 'link' === $widget['mode'] ) {
				return $widget['id'];
			}
		}
		return '';
	}
}
