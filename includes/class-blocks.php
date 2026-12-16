<?php
/**
 * Blocks.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the blocks and the script that runs them in the editor.
 */
class Blocks {

	const SCRIPT = 'podgagement-editor';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
	}

	/**
	 * Register the blocks.
	 */
	public static function register() {
		Render::register_style();
		Pictures::register_style();

		self::register_built_script( self::SCRIPT, 'editor' );

		foreach ( array( 'widget', 'reviews', 'review', 'rating', 'button' ) as $block ) {
			register_block_type(
				PODGAGEMENT_DIR . 'blocks/' . $block,
				array( 'render_callback' => array( __CLASS__, 'render_' . $block ) )
			);
		}
	}

	/**
	 * Register a script made by the build.
	 *
	 * @param string $handle Script handle.
	 * @param string $name   File name, without its extension.
	 */
	public static function register_built_script( $handle, $name ) {
		$file = PODGAGEMENT_DIR . "build/{$name}.asset.php";
		if ( ! file_exists( $file ) ) {
			return;
		}
		$asset = require $file;
		wp_register_script( $handle, PODGAGEMENT_URL . "build/{$name}.js", $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'podgagement' );
	}

	/**
	 * Give the editor what it needs to show its first controls.
	 */
	public static function editor_data() {
		wp_add_inline_script( self::SCRIPT, 'window.podgagement = ' . wp_json_encode( self::script_data() ) . ';', 'before' );
	}

	/**
	 * What the plugin's scripts need to know.
	 */
	public static function script_data() {
		return array(
			'connected'      => Options::is_connected(),
			'podcasts'       => Options::is_connected() ? array_map(
				static function ( $podcast ) {
					return array(
						'id'      => $podcast['id'],
						'title'   => $podcast['title'],
						'artwork' => $podcast['artwork'],
					);
				},
				Repository::site_podcasts()
			) : array(),
			'defaultPodcast' => Options::settings()['default_podcast'],
			'appUrl'         => Options::app_url(),
			'scriptUrl'      => Embeds::script_url(),
			'picturesUrl'    => Pictures::url(),
			'settingsUrl'    => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=podgagement-settings' ) : '',
		);
	}

	/**
	 * Add a category for the blocks.
	 *
	 * @param array[] $categories Block categories.
	 */
	public static function category( $categories ) {
		$categories[] = array(
			'slug'  => 'podgagement',
			'title' => 'Podgagement',
		);
		return $categories;
	}

	/**
	 * Put a block's HTML in its wrapper, which carries its alignment and styles.
	 *
	 * @param string $html Block HTML.
	 */
	private static function wrap( $html ) {
		return '' === $html ? '' : sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * The parts of a review turned on in a block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string[]
	 */
	private static function parts( array $attributes ) {
		return array_filter(
			Reviews::PARTS,
			static function ( $part ) use ( $attributes ) {
				return ! empty( $attributes[ 'show' . ucfirst( $part ) ] );
			}
		);
	}

	/**
	 * Saved widget.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_widget( $attributes ) {
		return self::wrap(
			Render::widget(
				array(
					'type'    => $attributes['widgetType'],
					'id'      => $attributes['widgetId'],
					'mode'    => $attributes['mode'],
					'podcast' => $attributes['podcastId'],
					'label'   => $attributes['label'],
				)
			)
		);
	}

	/**
	 * Review list.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_reviews( $attributes ) {
		return self::wrap(
			Render::reviews(
				array(
					'podcast'    => $attributes['podcastId'],
					'count'      => $attributes['count'],
					'min_rating' => $attributes['minRating'],
					'country'    => $attributes['country'],
					'platform'   => $attributes['platform'],
					'tag'        => $attributes['tag'],
					'sort'       => $attributes['sort'],
					'layout'     => $attributes['layout'],
					'columns'    => $attributes['columns'],
					'max_words'  => $attributes['maxWords'],
					'show'       => self::parts( $attributes ),
				)
			)
		);
	}

	/**
	 * One review.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_review( $attributes ) {
		return self::wrap(
			Render::review(
				array(
					'id'        => $attributes['reviewId'],
					'podcast'   => $attributes['podcastId'],
					'max_words' => $attributes['maxWords'],
					'show'      => self::parts( $attributes ),
				)
			)
		);
	}

	/**
	 * Average rating.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_rating( $attributes ) {
		return self::wrap(
			Render::rating(
				array(
					'podcast'   => $attributes['podcastId'],
					'stars'     => $attributes['showStars'],
					'count'     => $attributes['showCount'],
					'countries' => $attributes['showCountries'],
				)
			)
		);
	}

	/**
	 * Button to a public page. Colors and spacing go on the link, like the core
	 * Button block's.
	 *
	 * @param array $attributes Block attributes.
	 */
	public static function render_button( $attributes ) {
		$link = Render::page_link(
			array(
				'podcast' => $attributes['podcastId'],
				'page'    => $attributes['page'],
				'label'   => $attributes['label'],
				'popup'   => $attributes['popup'],
			)
		);
		if ( is_wp_error( $link ) ) {
			return Render::problem( $link );
		}
		$align = empty( $attributes['align'] ) ? '' : ' align' . sanitize_html_class( $attributes['align'] );
		return sprintf(
			'<div class="wp-block-button%s"><a %s href="%s">%s</a></div>',
			esc_attr( $align ),
			get_block_wrapper_attributes( array( 'class' => 'wp-block-button__link wp-element-button' ) ),
			esc_url( $link['url'] ),
			esc_html( $link['label'] )
		);
	}
}
