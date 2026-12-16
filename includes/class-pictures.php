<?php
/**
 * Pictures of what widgets and shortcodes look like.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Generic drawings, kept in assets/images/previews, that help people recognize a
 * widget before they pick it. They match the ones in Podgagement's own widget list.
 */
class Pictures {

	const STYLE = 'podgagement-pictures';

	/**
	 * The picture for each type of widget, by its template or by how its form appears.
	 * The first one is for widgets that don't say.
	 */
	const WIDGETS = array(
		'reviews'     => array( '' => 'reviews-list' ),
		'socialProof' => array(
			'card'       => 'social-proof-card',
			'bar'        => 'social-proof-bar',
			'scoreboard' => 'social-proof-scoreboard',
			'badge'      => 'social-proof-badge',
			'seal'       => 'social-proof-seal',
		),
		'rankings'    => array(
			'card'      => 'rankings-card',
			'spotlight' => 'rankings-spotlight',
			'world'     => 'rankings-world',
			'bar'       => 'rankings-bar',
			'badge'     => 'rankings-badge',
		),
		'love'        => array(
			'inline'   => 'love-inline',
			'floating' => 'love-floating',
			'button'   => 'love-button',
			'link'     => 'love-link',
		),
		'feedback'    => array(
			'inline'   => 'feedback-inline',
			'floating' => 'feedback-floating',
			'button'   => 'feedback-button',
			'link'     => 'feedback-link',
		),
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		// The classic widget settings; blocks load this with their own editor styles.
		add_action(
			'admin_enqueue_scripts',
			static function ( $screen ) {
				if ( 'widgets.php' === $screen ) {
					wp_enqueue_style( self::STYLE );
				}
			}
		);
		add_action(
			'customize_controls_enqueue_scripts',
			static function () {
				wp_enqueue_style( self::STYLE );
			}
		);
	}

	/**
	 * Register the styles for pictures and the choices that use them.
	 */
	public static function register_style() {
		Plugin::register_style( self::STYLE, 'pictures' );
	}

	/**
	 * The name of a widget's picture.
	 *
	 * @param array $widget Its "type", and "mode" or "template" if it has one.
	 */
	public static function widget( array $widget ) {
		$type = isset( $widget['type'] ) ? $widget['type'] : '';
		if ( ! isset( self::WIDGETS[ $type ] ) ) {
			return 'widget';
		}
		foreach ( array( 'mode', 'template' ) as $key ) {
			if ( ! empty( $widget[ $key ] ) && isset( self::WIDGETS[ $type ][ $widget[ $key ] ] ) ) {
				return self::WIDGETS[ $type ][ $widget[ $key ] ];
			}
		}
		return current( self::WIDGETS[ $type ] );
	}

	/**
	 * A picture's address.
	 *
	 * @param string $name Picture name; leave it out for the address they all start with.
	 */
	public static function url( $name = '' ) {
		return PODGAGEMENT_URL . 'assets/images/previews/' . ( '' === $name ? '' : $name . '.svg' );
	}
}
