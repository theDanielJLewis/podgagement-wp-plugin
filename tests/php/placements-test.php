<?php
/**
 * The shared script and automatic placements.
 *
 * @package Podgagement
 */

use Podgagement\Embeds;
use Podgagement\Options;

class Podgagement_Placements_Test extends Podgagement_TestCase {

	private function place( $scope, $position = 'after', $changes = array() ) {
		Options::update_settings(
			array( 'placements' => array( array_merge( array( 'id' => str_repeat( '9', 24 ), 'type' => 'love', 'scope' => $scope, 'position' => $position, 'title' => 'Form' ), $changes ) ) )
		);
	}

	private function content_at( $url ) {
		$this->go_to( $url );
		the_post();
		return apply_filters( 'the_content', get_the_content() );
	}

	private function footer() {
		ob_start();
		do_action( 'wp_footer' );
		return ob_get_clean();
	}

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null;
		// Core prints this itself, with a deprecation notice, when wp_footer runs alone.
		remove_action( 'wp_footer', 'the_block_template_skip_link' );
	}

	public function test_script_loads_once_in_the_footer_with_the_snippets_id() {
		do_action( 'wp_enqueue_scripts' );
		$this->public_widget( str_repeat( '9', 24 ), 'love', array( 'love' => array( 'mode' => 'inline' ) ) );
		do_shortcode( '[podgagement_widget id="' . str_repeat( '9', 24 ) . '"]' );
		ob_start();
		wp_print_head_scripts();
		$this->assertStringNotContainsString( 'widgets.js', ob_get_clean() );
		$footer = $this->footer();
		$this->assertSame( 1, substr_count( $footer, 'https://app.podgagement.test/js/widgets.js' ) );
		$this->assertStringContainsString( 'id="podgagement-jssdk"', $footer );
		$this->assertMatchesRegularExpression( '/<script[^>]+async/', $footer );
		$this->assertStringNotContainsString( 'widgets.js?ver', $footer );
	}

	public function test_script_can_load_only_where_needed() {
		Options::update_settings( array( 'load' => 'needed' ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_script_is( Embeds::HANDLE ) );
		$this->public_widget( str_repeat( '9', 24 ), 'love', array( 'love' => array( 'mode' => 'inline' ) ) );
		do_shortcode( '[podgagement_widget id="' . str_repeat( '9', 24 ) . '"]' );
		$this->assertTrue( wp_script_is( Embeds::HANDLE ) );
	}

	public function test_adds_a_widget_to_one_kind_of_page() {
		$post = self::factory()->post->create( array( 'post_content' => 'Episode notes' ) );
		$page = self::factory()->post->create( array( 'post_content' => 'About us', 'post_type' => 'page' ) );
		$this->place( 'type:post' );
		$this->assertMatchesRegularExpression( '/Episode notes.*pg-love/s', $this->content_at( get_permalink( $post ) ) );
		$this->assertStringNotContainsString( 'pg-love', $this->content_at( get_permalink( $page ) ) );
		$this->place( 'type:post', 'before' );
		$this->assertMatchesRegularExpression( '/pg-love.*Episode notes/s', $this->content_at( get_permalink( $post ) ) );
	}

	public function test_gives_a_category_its_own_widget() {
		$category = self::factory()->category->create();
		$inside   = self::factory()->post->create( array( 'post_category' => array( $category ) ) );
		$outside  = self::factory()->post->create();
		$this->place( 'term:' . $category );
		$this->assertStringContainsString( 'pg-love', $this->content_at( get_permalink( $inside ) ) );
		$this->assertStringNotContainsString( 'pg-love', $this->content_at( get_permalink( $outside ) ) );
	}

	public function test_leaves_other_content_alone() {
		$post  = self::factory()->post->create( array( 'post_content' => 'Main' ) );
		$other = self::factory()->post->create( array( 'post_content' => 'Related' ) );
		$this->place( 'all' );
		$this->content_at( get_permalink( $post ) );
		$GLOBALS['post'] = get_post( $other );
		setup_postdata( $GLOBALS['post'] );
		$this->assertStringNotContainsString( 'pg-love', apply_filters( 'the_content', 'Related' ) );
		$this->go_to( home_url( '/?feed=rss2' ) );
		$this->assertStringNotContainsString( 'pg-love', apply_filters( 'the_content', 'Main' ) );
	}

	public function test_floating_buttons_go_in_the_footer_once() {
		$this->place( 'all', 'after', array( 'mode' => 'floating' ) );
		$post = self::factory()->post->create();
		$this->assertStringNotContainsString( 'pg-love', $this->content_at( get_permalink( $post ) ) );
		$this->assertSame( 1, substr_count( $this->footer(), 'class="pg-love"' ) );
	}

	public function test_rejects_bad_placements() {
		foreach ( array( array( 'type' => 'nope' ), array( 'id' => '"><script>' ), array( 'scope' => 'type:<b>' ), array( 'scope' => 'anything' ) ) as $change ) {
			$this->place( 'all', 'after', $change );
			$this->assertSame( array(), Options::settings()['placements'] );
		}
	}
}
