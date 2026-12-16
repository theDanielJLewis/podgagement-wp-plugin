<?php
/**
 * Widgets for classic sidebars.
 *
 * @package Podgagement
 */

namespace Podgagement;

use WP_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Registers both sidebar widgets. The blocks work in sidebars too; these are for
 * classic widget screens and page builders that list widgets.
 */
class Sidebar_Widgets {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action(
			'widgets_init',
			static function () {
				register_widget( Saved_Widget::class );
				register_widget( Reviews_Widget::class );
			}
		);
	}
}

/**
 * What both widgets share.
 */
abstract class Sidebar_Widget extends WP_Widget {

	/**
	 * The HTML inside the widget.
	 *
	 * @param array $instance Settings.
	 */
	abstract protected function content( array $instance );

	/**
	 * Show the widget.
	 *
	 * @param array $args     Sidebar markup.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$content = $this->content( $instance );
		if ( '' === $content ) {
			return;
		}
		/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
		$title = apply_filters( 'widget_title', isset( $instance['title'] ) ? $instance['title'] : '', $instance, $this->id_base ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The theme's markup, and HTML escaped where it's built.
		echo $args['before_widget'];
		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title'];
		}
		echo $content;
		echo $args['after_widget'];
		// phpcs:enable
	}

	/**
	 * Show a text field.
	 *
	 * @param array  $instance Settings.
	 * @param string $name     Field name.
	 * @param string $label    Label.
	 * @param string $type     Input type.
	 */
	protected function text_field( $instance, $name, $label, $type = 'text' ) {
		printf(
			'<p><label for="%1$s">%2$s</label> <input class="%3$s" id="%1$s" name="%4$s" type="%5$s" value="%6$s"%7$s></p>',
			esc_attr( $this->get_field_id( $name ) ),
			esc_html( $label ),
			'number' === $type ? 'tiny-text' : 'widefat',
			esc_attr( $this->get_field_name( $name ) ),
			esc_attr( $type ),
			esc_attr( isset( $instance[ $name ] ) ? $instance[ $name ] : '' ),
			'number' === $type ? ' min="1" max="20"' : ''
		);
	}

	/**
	 * Show a list of choices.
	 *
	 * @param array    $instance Settings.
	 * @param string   $name     Field name.
	 * @param string   $label    Label.
	 * @param string[] $choices  Labels by value.
	 */
	protected function select_field( $instance, $name, $label, $choices ) {
		$current = isset( $instance[ $name ] ) ? (string) $instance[ $name ] : '';
		printf( '<p><label for="%1$s">%2$s</label> <select class="widefat" id="%1$s" name="%3$s">', esc_attr( $this->get_field_id( $name ) ), esc_html( $label ), esc_attr( $this->get_field_name( $name ) ) );
		foreach ( $choices as $value => $text ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, (string) $value, false ), esc_html( $text ) );
		}
		echo '</select></p>';
	}
}

/**
 * Any widget saved in Podgagement.
 */
class Saved_Widget extends Sidebar_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct( 'podgagement_widget', __( 'Podgagement widget', 'podgagement' ), array( 'description' => __( 'A widget you made in Podgagement: reviews, social proof, rankings, or a form.', 'podgagement' ) ) );
	}

	/**
	 * The widget's HTML.
	 *
	 * @param array $instance Settings.
	 */
	protected function content( array $instance ) {
		return Render::widget( isset( $instance['widget'] ) && is_array( $instance['widget'] ) ? $instance['widget'] : array() );
	}

	/**
	 * Save settings. The list's value is the widget's ID; keep what's needed to
	 * show it without calling the API.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 */
	public function update( $new_instance, $old_instance ) {
		// The widget editor sends saved settings through here again, without the list's value.
		$chosen = isset( $new_instance['widget']['id'] ) ? $new_instance['widget']['id'] : '';
		$id     = Plugin::clean_id( isset( $new_instance['widget_id'] ) ? $new_instance['widget_id'] : $chosen );
		$widget = array();
		foreach ( $this->saved_widgets() as $saved ) {
			if ( $saved['id'] === $id ) {
				$widget = array_intersect_key( $saved, array_flip( array( 'id', 'type', 'mode', 'podcast', 'label' ) ) );
			}
		}
		// Keep the choice if Podgagement couldn't be reached just now.
		if ( ! $widget && isset( $old_instance['widget']['id'] ) && $old_instance['widget']['id'] === $id ) {
			$widget = $old_instance['widget'];
		}
		return array(
			'title'  => sanitize_text_field( isset( $new_instance['title'] ) ? $new_instance['title'] : '' ),
			'widget' => $widget,
		);
	}

	/**
	 * Show settings.
	 *
	 * @param array $instance Settings.
	 */
	public function form( $instance ) {
		$current = isset( $instance['widget']['id'] ) ? $instance['widget']['id'] : '';
		$widgets = array_column( $this->saved_widgets(), null, 'id' );
		$titles  = array_column( Repository::site_podcasts(), 'title', 'id' );
		if ( $current && ! isset( $widgets[ $current ] ) ) {
			$widgets[ $current ] = array(
				'id'      => $current,
				'title'   => __( 'Current widget (not found in Podgagement)', 'podgagement' ),
				'podcast' => '',
			) + $instance['widget'];
		}
		$this->text_field( $instance, 'title', __( 'Title:', 'podgagement' ) );
		if ( ! $widgets ) {
			echo '<p>' . esc_html__( 'There are no widgets yet. Make one in Podgagement, then open this again.', 'podgagement' ) . '</p>';
			return '';
		}
		printf( '<fieldset class="podgagement-widget-picker"><legend>%s</legend><div class="podgagement-widget-picker__choices">', esc_html__( 'Choose a widget', 'podgagement' ) );
		foreach ( $widgets as $id => $widget ) {
			printf(
				'<label class="podgagement-choice"><input type="radio" name="%1$s" value="%2$s"%3$s><img class="podgagement-picture" src="%4$s" alt="" width="144" height="96"><span class="podgagement-choice__name">%5$s</span><span class="podgagement-choice__kind">%6$s</span></label>',
				esc_attr( $this->get_field_name( 'widget_id' ) ),
				esc_attr( $id ),
				checked( $current, $id, false ),
				esc_url( Pictures::url( Pictures::widget( $widget ) ) ),
				esc_html( self::name( $widget ) ),
				esc_html( count( $titles ) > 1 && isset( $titles[ $widget['podcast'] ] ) ? $titles[ $widget['podcast'] ] : '' )
			);
		}
		echo '</div></fieldset>';
		return '';
	}

	/**
	 * A widget's title, or what kind it is if it has none.
	 *
	 * @param array $widget Saved widget.
	 */
	private static function name( array $widget ) {
		$types = array(
			'reviews'     => __( 'Reviews', 'podgagement' ),
			'socialProof' => __( 'Social proof', 'podgagement' ),
			'rankings'    => __( 'Rankings', 'podgagement' ),
			'love'        => __( 'Rate and review', 'podgagement' ),
			'feedback'    => __( 'Feedback', 'podgagement' ),
		);
		if ( $widget['title'] ) {
			return $widget['title'];
		}
		return isset( $types[ $widget['type'] ] ) ? $types[ $widget['type'] ] : $widget['id'];
	}

	/**
	 * Every saved widget for this site's podcasts.
	 *
	 * @return array[]
	 */
	private function saved_widgets() {
		$all = array();
		foreach ( Options::settings()['podcasts'] as $podcast_id ) {
			$widgets = Repository::widgets( $podcast_id );
			$all     = is_wp_error( $widgets ) ? $all : array_merge( $all, $widgets );
		}
		return $all;
	}
}

/**
 * Latest reviews.
 */
class Reviews_Widget extends Sidebar_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct( 'podgagement_reviews', __( 'Podcast reviews', 'podgagement' ), array( 'description' => __( 'Your podcast’s latest reviews.', 'podgagement' ) ) );
	}

	/**
	 * The widget's HTML.
	 *
	 * @param array $instance Settings.
	 */
	protected function content( array $instance ) {
		return Render::reviews( array_diff_key( array_merge( $this->defaults(), $instance ), array( 'title' => 1 ) ) );
	}

	/**
	 * Settings for a new widget.
	 */
	private function defaults() {
		return array(
			'title'      => '',
			'podcast'    => '',
			'count'      => 3,
			'min_rating' => 4,
			'max_words'  => 40,
		);
	}

	/**
	 * Save settings.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 */
	public function update( $new_instance, $old_instance ) {
		$new_instance = array_merge( $this->defaults(), $new_instance );
		return array(
			'title'      => sanitize_text_field( $new_instance['title'] ),
			'podcast'    => 'all' === $new_instance['podcast'] ? 'all' : Plugin::clean_id( $new_instance['podcast'] ),
			'count'      => max( 1, min( 20, (int) $new_instance['count'] ) ),
			'min_rating' => max( 0, min( 5, (int) $new_instance['min_rating'] ) ),
			'max_words'  => max( 0, (int) $new_instance['max_words'] ),
		);
	}

	/**
	 * Show settings.
	 *
	 * @param array $instance Settings.
	 */
	public function form( $instance ) {
		$instance = array_merge( $this->defaults(), $instance );
		$titles   = array_column( Repository::site_podcasts(), 'title', 'id' );
		$this->text_field( $instance, 'title', __( 'Title:', 'podgagement' ) );
		if ( count( $titles ) > 1 ) {
			$this->select_field(
				$instance,
				'podcast',
				__( 'Podcast:', 'podgagement' ),
				array(
					''    => __( 'Default podcast', 'podgagement' ),
					'all' => __( 'All podcasts on this site', 'podgagement' ),
				) + $titles
			);
		}
		$this->text_field( $instance, 'count', __( 'Number of reviews:', 'podgagement' ), 'number' );
		$this->select_field(
			$instance,
			'min_rating',
			__( 'Lowest rating:', 'podgagement' ),
			array(
				0 => __( 'Any', 'podgagement' ),
				3 => __( '3 stars', 'podgagement' ),
				4 => __( '4 stars', 'podgagement' ),
				5 => __( '5 stars', 'podgagement' ),
			)
		);
		return '';
	}
}
