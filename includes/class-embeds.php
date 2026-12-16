<?php
/**
 * Podgagement's own embeds: the shared script and widget placements.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the same code Podgagement's "Get code" gives, the WordPress way.
 */
class Embeds {

	const HANDLE = 'podgagement-widgets';

	/**
	 * The placement class for each widget type.
	 */
	const CLASSES = array(
		'reviews'     => 'pg-reviews-widget',
		'socialProof' => 'pg-social-proof',
		'rankings'    => 'pg-rankings',
		'feedback'    => 'pg-feedback',
		'love'        => 'pg-love',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_everywhere' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'register_url_embeds' ) );
	}

	/**
	 * The shared script's URL. One script runs every kind of widget.
	 */
	public static function script_url() {
		return Options::app_url() . '/js/widgets.js';
	}

	/**
	 * Register the shared script, to load at the end of the page without blocking it.
	 */
	public static function register() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			self::script_url(),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Podgagement serves the current version from this URL.
			array(
				'strategy'  => 'async',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Add the shared script to this page.
	 */
	public static function enqueue() {
		self::register();
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Add the shared script to every page, so code pasted from Podgagement and
	 * links to the Love and Feedback pages work wherever they are.
	 */
	public static function enqueue_everywhere() {
		if ( 'everywhere' === Options::settings()['load'] && Options::is_connected() ) {
			self::enqueue();
		}
	}

	/**
	 * Match the snippet from Podgagement: the same ID stops a pasted snippet from
	 * loading the script a second time. The script also has to keep its own URL to
	 * find its other files, so optimizers are asked to leave it alone.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script's handle.
	 */
	public static function script_tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$html = new WP_HTML_Tag_Processor( $tag );
		if ( $html->next_tag( 'script' ) ) {
			$html->set_attribute( 'id', 'podgagement-jssdk' );
			$html->set_attribute( 'data-cfasync', 'false' );
			$html->set_attribute( 'data-no-optimize', '1' );
			$html->set_attribute( 'data-no-minify', '1' );
		}
		return $html->get_updated_html();
	}

	/**
	 * The HTML for a saved widget. It needs nothing from the API: Podgagement's
	 * script loads the widget's current settings in the visitor's browser.
	 *
	 * @param array $widget "type", "id", and for existing links "mode", "podcast", and "label".
	 * @return string HTML, or an empty string if the widget isn't valid.
	 */
	public static function placement( array $widget ) {
		$type = isset( $widget['type'] ) ? $widget['type'] : '';
		$id   = Plugin::clean_id( isset( $widget['id'] ) ? $widget['id'] : '' );
		if ( ! isset( self::CLASSES[ $type ] ) || '' === $id ) {
			return '';
		}

		if ( 'link' === ( isset( $widget['mode'] ) ? $widget['mode'] : '' ) && in_array( $type, array( 'love', 'feedback' ), true ) ) {
			$podcast = Plugin::clean_id( isset( $widget['podcast'] ) ? $widget['podcast'] : '' );
			if ( '' === $podcast ) {
				return '';
			}
			$label = isset( $widget['label'] ) && '' !== trim( $widget['label'] )
				? $widget['label']
				: ( 'love' === $type ? __( 'Rate and review', 'podgagement' ) : __( 'Send feedback', 'podgagement' ) );
			self::enqueue();
			return sprintf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( "pg-{$type}-widget", $id, self::page_base( $type ) . '/' . $podcast ) ),
				esc_html( $label )
			);
		}

		self::enqueue();
		return sprintf( '<div class="%s" data-widget-id="%s"></div>', esc_attr( self::CLASSES[ $type ] ), esc_attr( $id ) );
	}

	/**
	 * Where the Love and Feedback pages live.
	 *
	 * @param string $page "love" or "feedback".
	 */
	private static function page_base( $page ) {
		if ( defined( 'PODGAGEMENT_APP_URL' ) ) {
			return Options::app_url() . '/' . $page;
		}
		return 'love' === $page ? 'https://lovethepodcast.com' : 'https://podcastfeedback.com';
	}

	/**
	 * Make a link open in a popup when the script is on the page. Without the
	 * script, the same link opens the page itself.
	 *
	 * @param string $url        The public page's URL.
	 * @param string $page       "love" or "feedback".
	 * @param string $podcast_id Podcast ID.
	 */
	public static function popup_url( $url, $page, $podcast_id ) {
		self::enqueue();
		return add_query_arg( 'pg-' . $page, $podcast_id, $url );
	}

	/**
	 * Turn a pasted review or Wrapped address into an embed.
	 */
	public static function register_url_embeds() {
		$app = preg_quote( Options::app_url(), '#' );
		wp_embed_register_handler( 'podgagement-review', "#^{$app}/reviews/([a-f\d]{24})/?(?:[?\#].*)?$#i", array( __CLASS__, 'embed_review' ) );
		wp_embed_register_handler( 'podgagement-wrapped', "#^{$app}/wrapped/([\w-]+)/(\d{4})/?(?:[?\#].*)?$#i", array( __CLASS__, 'embed_wrapped' ) );
	}

	/**
	 * Embed for a review's address.
	 *
	 * @param array $matches URL matches.
	 */
	public static function embed_review( $matches ) {
		self::enqueue();
		return sprintf( '<div class="pg-one-review" data-review-id="%s"></div>', esc_attr( strtolower( $matches[1] ) ) );
	}

	/**
	 * Embed for a Wrapped address.
	 *
	 * @param array $matches URL matches.
	 */
	public static function embed_wrapped( $matches ) {
		return sprintf(
			'<iframe src="%s" title="%s" style="display:block;box-sizing:border-box;width:100%%;height:auto;aspect-ratio:16/9;min-height:min(560px,150vw,90vh);max-height:90vh;border:0;border-radius:12px;background:#020d17" loading="lazy" allow="web-share; clipboard-write"></iframe>',
			esc_url( Options::app_url() . '/wrapped/' . $matches[1] . '/' . $matches[2] . '/embed' ),
			/* translators: %s: year. */
			esc_attr( sprintf( __( 'Podcast Wrapped %s', 'podgagement' ), $matches[2] ) )
		);
	}
}
