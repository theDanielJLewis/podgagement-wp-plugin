<?php
/**
 * Builds the HTML that blocks, shortcodes, and sidebar widgets share.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Each method takes one set of options and returns HTML.
 */
class Render {

	const STYLE = 'podgagement';

	/**
	 * Register the stylesheet.
	 */
	public static function register_style() {
		Plugin::register_style( self::STYLE, 'podgagement' );
		wp_style_add_data( self::STYLE, 'path', PODGAGEMENT_DIR . 'assets/css/podgagement.css' );
	}

	/**
	 * Say what's wrong to people who can fix it, and nothing to visitors.
	 *
	 * @param WP_Error|string $error The problem.
	 */
	public static function problem( $error ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		wp_enqueue_style( self::STYLE );
		return sprintf(
			'<p class="podgagement-problem"><strong>%s</strong> %s <em>%s</em></p>',
			esc_html__( 'Podgagement:', 'podgagement' ),
			esc_html( is_wp_error( $error ) ? $error->get_error_message() : $error ),
			esc_html__( 'Visitors don’t see this message.', 'podgagement' )
		);
	}

	/**
	 * A saved Podgagement widget.
	 *
	 * @param array $options See Embeds::placement().
	 */
	public static function widget( array $options ) {
		if ( is_feed() ) {
			return '';
		}
		$html = Embeds::placement( $options );
		return '' === $html ? self::problem( __( 'Choose a widget to show.', 'podgagement' ) ) : $html;
	}

	/**
	 * A list of reviews.
	 *
	 * @param array $options podcast ("all" for every podcast on the site), count, min_rating,
	 *                       country, platform, tag, sort, layout, columns, show, max_words.
	 */
	public static function reviews( array $options ) {
		$options = array_merge(
			array(
				'podcast'    => '',
				'count'      => 6,
				'min_rating' => 4,
				'country'    => '',
				'platform'   => '',
				'tag'        => '',
				'sort'       => 'newest',
				'layout'     => 'list',
				'columns'    => 3,
				'show'       => Reviews::PARTS,
				'max_words'  => 0,
			),
			$options
		);

		$count      = max( 1, min( 50, (int) $options['count'] ) );
		$min_rating = max( 0, min( 5, (int) $options['min_rating'] ) );
		$countries  = array_filter( array_map( 'trim', explode( ',', strtolower( $options['country'] ) ) ), array( __CLASS__, 'is_country' ) );
		$highest    = 'highest' === $options['sort'];
		$filters    = array(
			'writtenOnly' => true,
			'limit'       => $count,
			'rating'      => $min_rating > 1 ? range( $min_rating, 5 ) : array(),
			'countryCode' => array_values( $countries ),
			'platform'    => array_filter( array( sanitize_key( $options['platform'] ) ) ),
			'tags'        => array_filter( array( sanitize_key( $options['tag'] ) ) ),
			'sortBy'      => $highest ? 'rating' : 'date',
		);

		$all      = 'all' === $options['podcast'];
		$podcasts = $all ? Options::settings()['podcasts'] : array( $options['podcast'] );
		$titles   = $all ? array_column( Repository::site_podcasts(), 'title', 'id' ) : array();
		$reviews  = array();
		$error    = $podcasts ? null : __( 'Choose podcasts in Podgagement → Settings.', 'podgagement' );
		foreach ( $podcasts as $podcast_id ) {
			$found = Repository::reviews( $podcast_id, array_filter( $filters ) );
			if ( is_wp_error( $found ) ) {
				$error = $found;
				continue;
			}
			foreach ( $found['reviews'] as $review ) {
				$review['podcastTitle'] = isset( $titles[ $podcast_id ] ) ? $titles[ $podcast_id ] : '';
				$reviews[]              = $review;
			}
		}
		if ( ! $reviews ) {
			return self::problem( $error ? $error : __( 'No reviews match these settings yet.', 'podgagement' ) );
		}
		if ( $all ) {
			usort(
				$reviews,
				static function ( $a, $b ) use ( $highest ) {
					$by_date = strcmp( isset( $b['date'] ) ? $b['date'] : '', isset( $a['date'] ) ? $a['date'] : '' );
					$by_star = ( isset( $b['rating'] ) ? $b['rating'] : 0 ) <=> ( isset( $a['rating'] ) ? $a['rating'] : 0 );
					return $highest && $by_star ? $by_star : $by_date;
				}
			);
			$reviews = array_slice( $reviews, 0, $count );
		}

		wp_enqueue_style( self::STYLE );
		$show  = array_intersect( Reviews::PARTS, (array) $options['show'] );
		$items = '';
		foreach ( $reviews as $review ) {
			$items .= Reviews::html( $review, $show, (int) $options['max_words'], $review['podcastTitle'] );
		}
		$grid = 'grid' === $options['layout'];
		return sprintf(
			'<div class="podgagement-reviews podgagement-reviews--%s"%s>%s</div>',
			$grid ? 'grid' : 'list',
			$grid ? ' style="--podgagement-columns:' . max( 1, min( 6, (int) $options['columns'] ) ) . '"' : '',
			$items
		);
	}

	/**
	 * Whether this is a two-letter country code.
	 *
	 * @param string $code Possible code.
	 */
	private static function is_country( $code ) {
		return 1 === preg_match( '/^[a-z]{2}$/', $code );
	}

	/**
	 * One review.
	 *
	 * @param array $options id, podcast, show, max_words.
	 */
	public static function review( array $options ) {
		$id = Plugin::clean_id( isset( $options['id'] ) ? $options['id'] : '' );
		if ( '' === $id ) {
			return self::problem( __( 'Choose a review to show.', 'podgagement' ) );
		}
		$review = Repository::review( isset( $options['podcast'] ) ? $options['podcast'] : '', $id );
		if ( is_wp_error( $review ) ) {
			return self::problem( $review );
		}
		wp_enqueue_style( self::STYLE );
		return Reviews::html(
			$review,
			isset( $options['show'] ) ? array_intersect( Reviews::PARTS, (array) $options['show'] ) : Reviews::PARTS,
			isset( $options['max_words'] ) ? (int) $options['max_words'] : 0
		);
	}

	/**
	 * The podcast's average rating and totals.
	 *
	 * @param array $options podcast, and whether to show stars, count, and countries.
	 */
	public static function rating( array $options ) {
		$options = array_merge(
			array(
				'podcast'   => '',
				'stars'     => true,
				'count'     => true,
				'countries' => false,
			),
			$options
		);
		$average = self::stat_value( $options['podcast'], 'average' );
		if ( is_wp_error( $average ) ) {
			return self::problem( $average );
		}
		$ratings   = self::stat_value( $options['podcast'], 'ratings' );
		$countries = self::stat_value( $options['podcast'], 'countries' );

		$number = number_format_i18n( $average, 1 );
		$html   = '';
		if ( $options['stars'] ) {
			$html .= sprintf( '<span class="podgagement-stars" style="--podgagement-rating:%s" aria-hidden="true">★★★★★</span> ', esc_attr( number_format( $average, 2, '.', '' ) ) );
		}
		$html .= sprintf(
			'<span class="podgagement-rating__average"><strong>%s</strong> %s</span>',
			esc_html( $number ),
			esc_html__( 'out of 5 stars', 'podgagement' )
		);

		$totals = array();
		if ( $options['count'] && ! is_wp_error( $ratings ) ) {
			/* translators: %s: number of ratings. */
			$totals[] = sprintf( _n( '%s rating', '%s ratings', (int) $ratings, 'podgagement' ), number_format_i18n( $ratings ) );
		}
		if ( $options['countries'] && ! is_wp_error( $countries ) ) {
			/* translators: %s: number of countries. */
			$totals[] = sprintf( _n( '%s country', '%s countries', (int) $countries, 'podgagement' ), number_format_i18n( $countries ) );
		}
		if ( 2 === count( $totals ) ) {
			/* translators: 1: total ratings, for example "1,234 ratings". 2: number of countries. */
			$totals = array( sprintf( __( '%1$s in %2$s', 'podgagement' ), $totals[0], $totals[1] ) );
		}
		if ( $totals ) {
			$html .= ' <span class="podgagement-rating__totals">' . esc_html( $totals[0] ) . '</span>';
		}

		wp_enqueue_style( self::STYLE );
		return '<div class="podgagement-rating">' . $html . '</div>';
	}

	/**
	 * One number, for use inside a sentence.
	 *
	 * @param string $podcast_id Podcast ID, or empty for the default.
	 * @param string $stat       average, ratings, reviews, countries, or platforms.
	 * @return float|WP_Error
	 */
	public static function stat_value( $podcast_id, $stat ) {
		$fields = array(
			'average'   => 'globalAverageRating',
			'ratings'   => 'ratings',
			'reviews'   => 'reviews',
			'countries' => 'countries',
			'platforms' => 'platforms',
		);
		if ( ! isset( $fields[ $stat ] ) ) {
			/* translators: %s: list of accepted values. */
			return new WP_Error( 'podgagement_stat', sprintf( __( 'Use one of these stats: %s.', 'podgagement' ), implode( ', ', array_keys( $fields ) ) ) );
		}
		$podcast = Repository::podcast( $podcast_id );
		if ( ! $podcast ) {
			return new WP_Error( 'podgagement_podcast_off', __( 'That podcast isn’t available. Check Podgagement → Settings.', 'podgagement' ) );
		}
		// Missing and zero both mean there's nothing to show yet.
		if ( empty( $podcast['stats'][ $fields[ $stat ] ] ) ) {
			return new WP_Error( 'podgagement_no_stat', __( 'This podcast has no ratings to show yet.', 'podgagement' ) );
		}
		return (float) $podcast['stats'][ $fields[ $stat ] ];
	}

	/**
	 * A link to one of the podcast's public pages.
	 *
	 * @param array $options podcast, page (love, follow, feedback, sponsor), label, popup.
	 * @return array{url: string, label: string}|WP_Error
	 */
	public static function page_link( array $options ) {
		$labels = array(
			'love'     => __( 'Rate and review', 'podgagement' ),
			'follow'   => __( 'Follow the podcast', 'podgagement' ),
			'feedback' => __( 'Send feedback', 'podgagement' ),
			'sponsor'  => __( 'Sponsor the podcast', 'podgagement' ),
		);
		$page   = isset( $options['page'], $labels[ $options['page'] ] ) ? $options['page'] : 'love';
		// Empty means the default, so a podcast that's turned off has to stay as it was asked for.
		$asked = isset( $options['podcast'] ) ? $options['podcast'] : '';
		$pages = Repository::pages( $asked );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		if ( empty( $pages[ $page ] ) ) {
			return new WP_Error( 'podgagement_page_off', __( 'That page isn’t available for this podcast. Check its settings in Podgagement.', 'podgagement' ) );
		}
		$url = $pages[ $page ];
		if ( ! empty( $options['popup'] ) && in_array( $page, array( 'love', 'feedback' ), true ) ) {
			$url = Embeds::popup_url( $url, $page, Options::resolve_podcast( $asked ) );
		}
		return array(
			'url'   => $url,
			'label' => isset( $options['label'] ) && '' !== trim( $options['label'] ) ? $options['label'] : $labels[ $page ],
		);
	}
}
