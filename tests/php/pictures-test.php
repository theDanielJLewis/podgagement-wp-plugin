<?php
/**
 * Pictures of widgets and shortcodes.
 *
 * @package Podgagement
 */

use Podgagement\Pictures;
use Podgagement\Shortcode_Docs;

/**
 * Widget and shortcode pictures.
 */
class Pictures_Test extends Podgagement_TestCase {

	private function saved( $digit, $type, array $settings ) {
		return array( 'id' => str_repeat( $digit, 24 ), 'podcastId' => self::POD_A, 'title' => "Widget $digit", 'type' => $type, $type => $settings );
	}

	public function test_every_picture_exists_and_is_used() {
		$used = array( 'widget' );
		foreach ( Pictures::WIDGETS as $pictures ) {
			$used = array_merge( $used, array_values( $pictures ) );
		}
		foreach ( Shortcode_Docs::all() as $shortcode ) {
			$used = array_merge( $used, array_column( $shortcode['examples'], 'picture' ) );
		}
		$files = array_map(
			static function ( $file ) {
				return basename( $file, '.svg' );
			},
			glob( PODGAGEMENT_DIR . 'assets/images/previews/*.svg' )
		);
		$this->assertEqualsCanonicalizing( array_values( array_unique( $used ) ), $files );
	}

	public function test_picks_a_picture_for_any_widget() {
		$this->assertSame( 'love-floating', Pictures::widget( array( 'type' => 'love', 'mode' => 'floating', 'template' => '' ) ) );
		$this->assertSame( 'rankings-world', Pictures::widget( array( 'type' => 'rankings', 'mode' => '', 'template' => 'world' ) ) );
		$this->assertSame( 'social-proof-card', Pictures::widget( array( 'type' => 'socialProof', 'template' => 'brand-new' ) ) );
		$this->assertSame( 'reviews-list', Pictures::widget( array( 'type' => 'reviews' ) ) );
		$this->assertSame( 'widget', Pictures::widget( array( 'type' => 'brandNew' ) ) );
	}

	public function test_widgets_and_placements_come_with_pictures() {
		$this->be( 'administrator' );
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array( 'widgets' => array( $this->saved( '7', 'rankings', array( 'template' => 'badge' ) ) ) );
		$widget = rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/widgets' ) )->get_data()[0];
		$this->assertSame( 'rankings-badge', $widget['picture'] );

		$request = new WP_REST_Request( 'POST', '/podgagement/v1/settings' );
		$request->set_param( 'placements', array( $widget + array( 'scope' => 'all' ) ) );
		rest_do_request( $request );
		$settings = rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/settings' ) )->get_data()['settings'];
		$this->assertSame( 'rankings-badge', $settings['placements'][0]['picture'] );
		$this->assertArrayNotHasKey( 'picture', Podgagement\Options::settings()['placements'][0] );
	}

	public function test_sidebar_widget_settings_show_pictures() {
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array( 'widgets' => array( $this->saved( '7', 'feedback', array( 'mode' => 'link' ) ), array( 'title' => '' ) + $this->saved( '8', 'reviews', array() ) ) );
		$form = static function ( array $instance ) {
			ob_start();
			( new Podgagement\Saved_Widget() )->form( $instance );
			return ob_get_clean();
		};
		$html = $form( array( 'widget' => array( 'id' => str_repeat( '8', 24 ), 'type' => 'reviews' ) ) );
		$this->assertStringContainsString( 'previews/feedback-link.svg', $html );
		$this->assertMatchesRegularExpression( '/value="8{24}"\s+checked=.checked.><img[^>]+reviews-list\.svg/', $html );
		$this->assertSame( 1, substr_count( $html, 'checked=' ) );
		$this->assertStringContainsString( '>Reviews</span>', $html );
		// One that was deleted in Podgagement stays chosen.
		$this->assertMatchesRegularExpression( '/value="9{24}"\s+checked=.checked.><img[^>]+love-button\.svg/', $form( array( 'widget' => array( 'id' => str_repeat( '9', 24 ), 'type' => 'love', 'mode' => 'button' ) ) ) );
	}
}
