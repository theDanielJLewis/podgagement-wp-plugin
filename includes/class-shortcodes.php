<?php
/**
 * Shortcodes.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes for the classic editor, page builders, and text inside paragraphs.
 */
class Shortcodes {

	/**
	 * Register them.
	 */
	public static function init() {
		add_shortcode( 'podgagement_widget', array( __CLASS__, 'widget' ) );
		add_shortcode( 'podgagement_reviews', array( __CLASS__, 'reviews' ) );
		add_shortcode( 'podgagement_review', array( __CLASS__, 'review' ) );
		add_shortcode( 'podgagement_rating', array( __CLASS__, 'rating' ) );
		add_shortcode( 'podgagement_stat', array( __CLASS__, 'stat' ) );
		add_shortcode( 'podgagement_button', array( __CLASS__, 'button' ) );
	}

	/**
	 * The shortcode for a saved widget.
	 *
	 * @param string $id Widget ID.
	 */
	public static function for_widget( $id ) {
		return sprintf( '[podgagement_widget id="%s"]', $id );
	}

	/**
	 * Whether a shortcode value means yes.
	 *
	 * @param string $value Attribute value.
	 */
	private static function yes( $value ) {
		return ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'no', 'false', 'off' ), true );
	}

	/**
	 * The review parts named in a comma-separated list.
	 *
	 * @param string $value Attribute value.
	 * @return string[]
	 */
	private static function parts( $value ) {
		return array_map( 'trim', explode( ',', strtolower( $value ) ) );
	}

	/**
	 * [podgagement_widget id="…"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function widget( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => '',
				'label' => '',
			),
			$atts,
			'podgagement_widget'
		);
		$id   = Plugin::clean_id( $atts['id'] );
		if ( '' === $id ) {
			return Render::problem( __( 'Choose a widget to show.', 'podgagement' ) );
		}
		$widget = Repository::widget( $id );
		if ( is_wp_error( $widget ) ) {
			return Render::problem( $widget );
		}
		if ( '' !== trim( $atts['label'] ) ) {
			$widget['label'] = $atts['label'];
		}
		return Render::widget( $widget );
	}

	/**
	 * [podgagement_reviews count="6" min_rating="4"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function reviews( $atts ) {
		$atts         = shortcode_atts(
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
				'show'       => implode( ',', Reviews::PARTS ),
				'max_words'  => 0,
			),
			$atts,
			'podgagement_reviews'
		);
		$atts['show'] = self::parts( $atts['show'] );
		return Render::reviews( $atts );
	}

	/**
	 * [podgagement_review id="…"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function review( $atts ) {
		$atts         = shortcode_atts(
			array(
				'id'        => '',
				'podcast'   => '',
				'show'      => implode( ',', Reviews::PARTS ),
				'max_words' => 0,
			),
			$atts,
			'podgagement_review'
		);
		$atts['show'] = self::parts( $atts['show'] );
		return Render::review( $atts );
	}

	/**
	 * [podgagement_rating]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function rating( $atts ) {
		$atts = shortcode_atts(
			array(
				'podcast'   => '',
				'stars'     => 'yes',
				'count'     => 'yes',
				'countries' => 'no',
			),
			$atts,
			'podgagement_rating'
		);
		foreach ( array( 'stars', 'count', 'countries' ) as $flag ) {
			$atts[ $flag ] = self::yes( $atts[ $flag ] );
		}
		return Render::rating( $atts );
	}

	/**
	 * [podgagement_stat stat="ratings"], a plain number for use in a sentence.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function stat( $atts ) {
		$atts  = shortcode_atts(
			array(
				'podcast' => '',
				'stat'    => 'average',
			),
			$atts,
			'podgagement_stat'
		);
		$value = Render::stat_value( $atts['podcast'], $atts['stat'] );
		if ( is_wp_error( $value ) ) {
			return Render::problem( $value );
		}
		return esc_html( number_format_i18n( $value, 'average' === $atts['stat'] ? 1 : 0 ) );
	}

	/**
	 * [podgagement_button page="love"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function button( $atts ) {
		$atts          = shortcode_atts(
			array(
				'podcast' => '',
				'page'    => 'love',
				'label'   => '',
				'popup'   => 'yes',
				'style'   => 'button',
			),
			$atts,
			'podgagement_button'
		);
		$atts['popup'] = self::yes( $atts['popup'] );
		$link          = Render::page_link( $atts );
		if ( is_wp_error( $link ) ) {
			return Render::problem( $link );
		}
		$html = sprintf(
			'<a%s href="%s">%s</a>',
			'link' === $atts['style'] ? '' : ' class="wp-block-button__link wp-element-button"',
			esc_url( $link['url'] ),
			esc_html( $link['label'] )
		);
		if ( 'link' === $atts['style'] ) {
			return $html;
		}
		wp_enqueue_style( 'wp-block-button' );
		return '<div class="wp-block-button">' . $html . '</div>';
	}
}
