<?php
/**
 * Turns a review into HTML or text.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Review formatting. Reviews are written by the public, so all of their text is
 * escaped here.
 */
class Reviews {

	/**
	 * What a displayed review can show.
	 */
	const PARTS = array( 'rating', 'title', 'author', 'country', 'platform', 'date' );

	/**
	 * Escape review text for HTML. Square brackets too: WordPress runs shortcodes
	 * after blocks, so "[something]" in a review would otherwise be run. Unlike
	 * esc_html(), this also escapes entities someone typed, such as "&#91;".
	 *
	 * @param string $text Plain text.
	 */
	private static function escape( $text ) {
		return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Platform names.
	 *
	 * @param string $slug Platform slug.
	 */
	public static function platform_name( $slug ) {
		$names = array(
			'applepodcasts'  => 'Apple Podcasts',
			'lovethepodcast' => 'LovethePodcast.com',
			'spotify'        => 'Spotify',
			'goodpods'       => 'Goodpods',
			'podchaser'      => 'Podchaser',
			'stitcher'       => 'Stitcher',
			'castbox'        => 'Castbox',
			'podpage'        => 'Podpage',
		);
		return isset( $names[ $slug ] ) ? $names[ $slug ] : ucfirst( (string) $slug );
	}

	/**
	 * A country's name in the site's language.
	 *
	 * @param string $code Two-letter code.
	 */
	public static function country_name( $code ) {
		if ( ! is_string( $code ) || ! preg_match( '/^[a-z]{2}$/i', $code ) ) {
			return '';
		}
		$code = strtoupper( $code );
		$name = class_exists( '\Locale' ) ? \Locale::getDisplayRegion( 'und-' . $code, get_locale() ) : '';
		return $name ? $name : $code;
	}

	/**
	 * The review's date in the site's format.
	 *
	 * @param array $review The review.
	 */
	public static function date( array $review ) {
		$time = isset( $review['date'] ) ? strtotime( $review['date'] ) : false;
		return $time ? wp_date( get_option( 'date_format' ), $time ) : '';
	}

	/**
	 * Who wrote the review.
	 *
	 * @param array $review The review.
	 */
	public static function author( array $review ) {
		foreach ( array( 'name', 'username' ) as $field ) {
			if ( ! empty( $review['author'][ $field ] ) ) {
				// The API decodes titles and text, but not names.
				return html_entity_decode( $review['author'][ $field ], ENT_QUOTES, 'UTF-8' );
			}
		}
		return __( 'Anonymous', 'podgagement' );
	}

	/**
	 * Full and empty stars.
	 *
	 * @param int $rating 1 to 5.
	 */
	private static function stars( $rating ) {
		$rating = max( 0, min( 5, (int) round( $rating ) ) );
		return sprintf(
			'<span class="pg-review-rating podgagement-review__rating" role="img" aria-label="%s"><span class="pg-full-star" aria-hidden="true">%s</span><span class="pg-empty-star" aria-hidden="true">%s</span></span>',
			/* translators: %d: number of stars, 1 to 5. */
			esc_attr( sprintf( _n( '%d out of 5 stars', '%d out of 5 stars', $rating, 'podgagement' ), $rating ) ),
			str_repeat( '★', $rating ),
			str_repeat( '☆', 5 - $rating )
		);
	}

	/**
	 * Split text into paragraphs.
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	private static function paragraphs( $text ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R+/u', (string) $text ) ) ) );
	}

	/**
	 * A review as HTML. It has the same class names as Podgagement's own embed, so
	 * styles written for that work here too.
	 *
	 * @param array  $review    The review.
	 * @param array  $show      Which of PARTS to show.
	 * @param int    $max_words Shorten longer reviews to this many words; 0 for no limit.
	 * @param string $podcast   Podcast title to show, if any.
	 */
	public static function html( array $review, array $show = self::PARTS, $max_words = 0, $podcast = '' ) {
		$html = '<figure class="podgagement-review pg-review-item">';

		if ( in_array( 'rating', $show, true ) && ! empty( $review['rating'] ) ) {
			$html .= self::stars( $review['rating'] );
		}
		if ( in_array( 'title', $show, true ) && ! empty( $review['title'] ) ) {
			$html .= '<p class="pg-review-title podgagement-review__title">' . self::escape( $review['title'] ) . '</p>';
		}
		if ( ! empty( $review['content'] ) ) {
			$content = $review['content'];
			$more    = '';
			if ( $max_words > 0 && count( preg_split( '/\s+/u', trim( $content ) ) ) > $max_words ) {
				$content = implode( ' ', array_slice( preg_split( '/\s+/u', trim( $content ) ), 0, $max_words ) ) . '…';
				if ( ! empty( $review['shareUrl'] ) ) {
					$more = sprintf(
						' <a class="podgagement-review__more" href="%s">%s<span class="screen-reader-text"> %s</span></a>',
						esc_url( $review['shareUrl'] ),
						esc_html__( 'Read more', 'podgagement' ),
						/* translators: %s: reviewer's name. */
						self::escape( sprintf( __( 'of the review by %s', 'podgagement' ), self::author( $review ) ) )
					);
				}
			}
			$html .= '<blockquote class="pg-review-content podgagement-review__content"><p>' . implode( '</p><p>', array_map( array( __CLASS__, 'escape' ), self::paragraphs( $content ) ) ) . $more . '</p></blockquote>';
		}

		$meta = array();
		if ( in_array( 'author', $show, true ) ) {
			$meta[] = '<span class="pg-review-author">' . self::escape( self::author( $review ) ) . '</span>';
		}
		if ( '' !== $podcast ) {
			$meta[] = '<span class="podgagement-review__podcast">' . self::escape( $podcast ) . '</span>';
		}
		$country = in_array( 'country', $show, true ) && isset( $review['countryCode'] ) ? self::country_name( $review['countryCode'] ) : '';
		if ( $country ) {
			$meta[] = '<span class="pg-review-country">' . self::escape( $country ) . '</span>';
		}
		if ( in_array( 'platform', $show, true ) && ! empty( $review['platform'] ) ) {
			$meta[] = '<span class="pg-review-platform">' . self::escape( self::platform_name( $review['platform'] ) ) . '</span>';
		}
		$date = in_array( 'date', $show, true ) ? self::date( $review ) : '';
		if ( $date ) {
			$meta[] = sprintf( '<time class="pg-review-date" datetime="%s">%s</time>', esc_attr( gmdate( 'Y-m-d', strtotime( $review['date'] ) ) ), esc_html( $date ) );
		}
		if ( $meta ) {
			$html .= '<figcaption class="pg-review-meta podgagement-review__meta">' . implode( ' <span aria-hidden="true">&bull;</span> ', $meta ) . '</figcaption>';
		}
		return $html . '</figure>';
	}

	/**
	 * "5-star review by Pat on Apple Podcasts in Canada, March 3, 2026".
	 *
	 * @param array $review The review.
	 */
	private static function credit( array $review ) {
		$rating = empty( $review['rating'] ) ? 0 : (int) $review['rating'];
		$author = self::author( $review );
		if ( $rating ) {
			/* translators: 1: number of stars, 2: reviewer's name. */
			$credit = empty( $review['content'] ) ? __( '%1$d-star rating by %2$s', 'podgagement' ) : __( '%1$d-star review by %2$s', 'podgagement' );
			$credit = sprintf( $credit, $rating, $author );
		} else {
			/* translators: %s: reviewer's name. */
			$credit = sprintf( __( 'Review by %s', 'podgagement' ), $author );
		}
		if ( ! empty( $review['platform'] ) ) {
			/* translators: 1: "5-star review by Pat", 2: platform name. */
			$credit = sprintf( __( '%1$s on %2$s', 'podgagement' ), $credit, self::platform_name( $review['platform'] ) );
		}
		$country = isset( $review['countryCode'] ) ? self::country_name( $review['countryCode'] ) : '';
		if ( $country ) {
			/* translators: 1: "5-star review by Pat on Apple Podcasts", 2: country name. */
			$credit = sprintf( __( '%1$s in %2$s', 'podgagement' ), $credit, $country );
		}
		$date = self::date( $review );
		/* translators: 1: "5-star review by Pat on Apple Podcasts in Canada", 2: date. */
		return $date ? sprintf( __( '%1$s, %2$s', 'podgagement' ), $credit, $date ) : $credit;
	}

	/**
	 * Escape characters that mean something in Markdown.
	 *
	 * @param string $text Plain text.
	 */
	private static function markdown_text( $text ) {
		return preg_replace( '/([\\\\`*_\[\]<>])/', '\\\\$1', $text );
	}

	/**
	 * Keep "[something]" in a copied review from running as a shortcode. Editors
	 * decode escaped brackets when they save, so put an invisible character in it.
	 *
	 * @param string $text Plain text.
	 */
	private static function without_shortcodes( $text ) {
		return preg_replace( '~\[(?=/?\w)~', "[\u{2060}", $text );
	}

	/**
	 * Every way to copy a review.
	 *
	 * @param array  $review     The review.
	 * @param string $podcast_id Its podcast.
	 * @return array<string, string>
	 */
	public static function formats( array $review, $podcast_id ) {
		$credit     = self::without_shortcodes( self::credit( $review ) );
		$title      = isset( $review['title'] ) ? self::without_shortcodes( trim( $review['title'] ) ) : '';
		$paragraphs = self::paragraphs( isset( $review['content'] ) ? self::without_shortcodes( $review['content'] ) : '' );
		$stars      = empty( $review['rating'] ) ? '' : str_repeat( '★', (int) $review['rating'] ) . str_repeat( '☆', 5 - (int) $review['rating'] );

		$quote_parts = $paragraphs ? $paragraphs : array_filter( array( $title ) );

		$line = $quote_parts ? '“' . implode( ' ', $quote_parts ) . '” — ' . $credit : $credit;
		$text = implode( "\n\n", array_filter( array_merge( array( $stars, $title ), $paragraphs, array( '— ' . $credit ) ) ) );

		$markdown = array_merge(
			$title ? array( '**' . self::markdown_text( $title ) . '**' ) : array(),
			array_map( array( __CLASS__, 'markdown_text' ), $paragraphs ),
			array( '*' . self::markdown_text( $credit ) . '*' )
		);

		$html_title = $title ? '<p><strong>' . self::escape( $title ) . '</strong></p>' : '';
		$html_body  = $paragraphs ? '<p>' . implode( "</p>\n<p>", array_map( array( __CLASS__, 'escape' ), $paragraphs ) ) . '</p>' : '';

		$blocks = '';
		foreach ( array_merge( $title ? array( '<strong>' . self::escape( $title ) . '</strong>' ) : array(), array_map( array( __CLASS__, 'escape' ), $paragraphs ) ) as $paragraph ) {
			$blocks .= "<!-- wp:paragraph -->\n<p>{$paragraph}</p>\n<!-- /wp:paragraph -->\n";
		}

		return array(
			'line'      => $line,
			'text'      => $text,
			'markdown'  => '> ' . str_replace( "\n", "\n> ", implode( "\n\n", $markdown ) ),
			'html'      => "<blockquote>\n" . implode( "\n", array_filter( array( $html_title, $html_body, '<p><cite>' . self::escape( $credit ) . '</cite></p>' ) ) ) . "\n</blockquote>",
			'block'     => "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . trim( $blocks ) . '<cite>' . self::escape( $credit ) . "</cite></blockquote>\n<!-- /wp:quote -->",
			'shortcode' => sprintf( '[podgagement_review id="%s" podcast="%s"]', $review['id'], $podcast_id ),
			'embed'     => sprintf( '<div class="pg-one-review" data-review-id="%s"></div>', $review['id'] ),
			'url'       => isset( $review['shareUrl'] ) ? $review['shareUrl'] : '',
		);
	}

	/**
	 * A review for the admin screens and the block editor.
	 *
	 * @param array  $review     From the API.
	 * @param string $podcast_id Its podcast.
	 */
	public static function for_admin( array $review, $podcast_id ) {
		return array(
			'id'       => $review['id'],
			'podcast'  => $podcast_id,
			'rating'   => empty( $review['rating'] ) ? 0 : (int) $review['rating'],
			'title'    => isset( $review['title'] ) ? $review['title'] : '',
			'content'  => isset( $review['content'] ) ? $review['content'] : '',
			'author'   => self::author( $review ),
			'platform' => isset( $review['platform'] ) ? self::platform_name( $review['platform'] ) : '',
			'country'  => isset( $review['countryCode'] ) ? self::country_name( $review['countryCode'] ) : '',
			'date'     => self::date( $review ),
			'formats'  => self::formats( $review, $podcast_id ),
		);
	}
}
