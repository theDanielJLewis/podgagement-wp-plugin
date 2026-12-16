<?php
/**
 * Admin screens, dashboard widget, and notices.
 *
 * @package Podgagement
 */

namespace Podgagement;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Admin {

	const SCRIPT = 'podgagement-admin';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PODGAGEMENT_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Add the menu.
	 */
	public static function menu() {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Menu icons are data URIs, read from this plugin's folder.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( PODGAGEMENT_DIR . 'assets/images/menu-icon.svg' ) );
		add_menu_page( __( 'Podcast reviews', 'podgagement' ), 'Podgagement', 'edit_posts', 'podgagement', array( __CLASS__, 'screen' ), $icon, 58 );
		add_submenu_page( 'podgagement', __( 'Podcast reviews', 'podgagement' ), __( 'Reviews', 'podgagement' ), 'edit_posts', 'podgagement', array( __CLASS__, 'screen' ) );
		add_submenu_page( 'podgagement', __( 'Podgagement widgets', 'podgagement' ), __( 'Widgets', 'podgagement' ), 'edit_posts', 'podgagement-widgets', array( __CLASS__, 'screen' ) );
		$shortcodes = add_submenu_page( 'podgagement', __( 'Podgagement shortcodes', 'podgagement' ), __( 'Shortcodes', 'podgagement' ), 'edit_posts', 'podgagement-shortcodes', array( __CLASS__, 'screen' ) );
		add_action( "load-{$shortcodes}", array( __CLASS__, 'shortcodes_help' ) );
		add_submenu_page( 'podgagement', __( 'Podgagement settings', 'podgagement' ), __( 'Settings', 'podgagement' ), 'manage_options', 'podgagement-settings', array( __CLASS__, 'screen' ) );
	}

	/**
	 * Fill in the Help tab at the top of the Shortcodes screen.
	 */
	public static function shortcodes_help() {
		$screen = get_current_screen();
		$screen->add_help_tab(
			array(
				'id'      => 'podgagement-using',
				'title'   => __( 'Using shortcodes', 'podgagement' ),
				'content' => '<p>' . esc_html__( 'Paste a shortcode where you want it to appear. They work in the classic editor, text widgets, most page builders, and the block editor’s Shortcode block.', 'podgagement' ) . '</p><p>' . esc_html__( 'Options go inside the brackets, in any order. Put each value in straight quotes, like the examples. Leave an option out to use its default.', 'podgagement' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'podgagement-podcasts',
				'title'   => __( 'Choosing a podcast', 'podgagement' ),
				'content' => '<p>' . esc_html__( 'Shortcodes use your default podcast unless you name another one. Choose a podcast at the top of this screen to add its ID to the examples. An administrator can change the default in Podgagement → Settings.', 'podgagement' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'podgagement-trouble',
				'title'   => __( 'If nothing appears', 'podgagement' ),
				'content' => '<p>' . esc_html__( 'Look at the page while you’re logged in. If something’s wrong, people who can write posts see a message where the shortcode is. Visitors see nothing there.', 'podgagement' ) . '</p>',
			)
		);
	}

	/**
	 * Which of the plugin's screens this is.
	 *
	 * @return string reviews, widgets, shortcodes, settings, or an empty string.
	 */
	private static function current_screen() {
		$page    = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
		$screens = array(
			'podgagement'            => 'reviews',
			'podgagement-widgets'    => 'widgets',
			'podgagement-shortcodes' => 'shortcodes',
			'podgagement-settings'   => 'settings',
		);
		return isset( $screens[ $page ] ) ? $screens[ $page ] : '';
	}

	/**
	 * Load the screens' script.
	 */
	public static function assets() {
		if ( ! self::current_screen() ) {
			return;
		}
		Blocks::register_built_script( self::SCRIPT, 'admin' );
		$result = isset( $_GET['podgagement_result'] ) ? sanitize_key( $_GET['podgagement_result'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		wp_add_inline_script(
			self::SCRIPT,
			'window.podgagement = ' . wp_json_encode(
				Blocks::script_data() + array(
					'screen'     => self::current_screen(),
					'result'     => $result,
					'shortcodes' => 'shortcodes' === self::current_screen() ? Shortcode_Docs::all() : array(),
				)
			) . ';',
			'before'
		);
		wp_enqueue_script( self::SCRIPT );
		Plugin::register_style( 'podgagement-admin', 'admin', array( 'wp-components', Pictures::STYLE ) );
		wp_enqueue_style( 'podgagement-admin' );
	}

	/**
	 * A screen's container; the script fills it in.
	 */
	public static function screen() {
		printf(
			'<div class="wrap podgagement-screen"><h1 class="wp-heading-inline">%s</h1><div id="podgagement-admin"><p>%s</p></div></div>',
			esc_html( get_admin_page_title() ),
			esc_html__( 'Loading…', 'podgagement' )
		);
	}

	/**
	 * Say when Podgagement stops accepting the connection, since the site keeps showing
	 * saved copies and nothing looks wrong.
	 */
	public static function notices() {
		$connection = Options::connection();
		if ( empty( $connection['invalid'] ) || ! current_user_can( 'manage_options' ) || 'settings' === self::current_screen() ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Podgagement no longer accepts this site’s connection, so your reviews and ratings have stopped updating.', 'podgagement' ),
			esc_url( admin_url( 'admin.php?page=podgagement-settings' ) ),
			esc_html__( 'Reconnect', 'podgagement' )
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 */
	public static function plugin_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=podgagement-settings' ) ), esc_html__( 'Settings', 'podgagement' ) ) );
		return $links;
	}

	/**
	 * Add the dashboard widget.
	 */
	public static function dashboard() {
		if ( Options::is_connected() && Options::settings()['podcasts'] && current_user_can( 'edit_posts' ) ) {
			wp_add_dashboard_widget( 'podgagement_dashboard', __( 'Podcast ratings and reviews', 'podgagement' ), array( __CLASS__, 'dashboard_widget' ) );
			wp_enqueue_style( Render::STYLE );
		}
	}

	/**
	 * Each podcast's rating, and the newest reviews.
	 */
	public static function dashboard_widget() {
		foreach ( Repository::site_podcasts() as $podcast ) {
			echo '<h3><strong>' . esc_html( $podcast['title'] ) . '</strong></h3>';
			echo Render::rating( array( 'podcast' => $podcast['id'], 'countries' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Escaped in Render.
		}
		echo '<h3>' . esc_html__( 'Newest reviews', 'podgagement' ) . '</h3>';
		// Every rating, good or bad: this is for the podcaster.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Render.
		echo Render::reviews(
			array(
				'podcast'    => 'all',
				'count'      => 3,
				'min_rating' => 0,
				'max_words'  => 30,
			)
		);
		printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( admin_url( 'admin.php?page=podgagement' ) ), esc_html__( 'See and copy reviews', 'podgagement' ) );
	}

	/**
	 * Suggest text for the site's privacy policy.
	 */
	public static function privacy() {
		wp_add_privacy_policy_content(
			'Podgagement',
			wp_kses_post(
				'<p>' . __( 'This site uses Podgagement to show podcast ratings and reviews and to collect feedback. Pages with Podgagement features load a script from app.podgagement.com, which receives your IP address and browser details. If you send a review, a message, or a voicemail through one of its forms, Podgagement receives what you enter, and Cloudflare Turnstile checks that you’re a person.', 'podgagement' ) . '</p>'
			)
		);
	}
}
