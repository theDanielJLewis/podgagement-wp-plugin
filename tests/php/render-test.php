<?php
/**
 * What visitors see.
 *
 * @package Podgagement
 */

use Podgagement\Options;
use Podgagement\Reviews;

class Podgagement_Render_Test extends Podgagement_TestCase {

	public function test_lists_reviews_with_the_default_podcast() {
		$html = do_shortcode( '[podgagement_reviews]' );
		$this->assertStringContainsString( 'Author 1', $html );
		$this->assertStringContainsString( '<p>First line 1</p><p>Second line 1</p>', $html );
		$this->assertStringContainsString( 'rating=4%2C5', $this->requests[0] );
		$this->assertStringContainsString( 'writtenOnly=true', $this->requests[0] );
	}

	public function test_combines_all_podcasts_newest_first() {
		$html = do_shortcode( '[podgagement_reviews podcast="all" count="2"]' );
		$this->assertLessThan( strpos( $html, 'Author 3' ), strpos( $html, 'Author 2' ) );
		$this->assertStringNotContainsString( 'Author 1', $html );
		$this->assertStringContainsString( 'Second Act', $html );
	}

	public function test_highest_puts_stars_before_dates() {
		$html = do_shortcode( '[podgagement_reviews podcast="all" sort="highest"]' );
		$this->assertLessThan( strpos( $html, 'Author 2' ), strpos( $html, 'Author 1' ) );
	}

	public function test_review_text_cannot_add_html_or_run_shortcodes() {
		add_shortcode( 'danger', static function () { return 'SHORTCODE RAN'; } );
		$bad = '<script>alert(1)</script>[danger]';
		$this->answers[ '/podcasts/' . self::POD_A . '/reviews' ]['reviews'] = array(
			$this->review( '1', '2026-01-01', array( 'title' => $bad, 'content' => $bad, 'author' => array( 'name' => $bad ), 'platform' => $bad, 'countryCode' => $bad ) ),
		);
		// Through the_content, so blocks run first and shortcodes after.
		$html = apply_filters( 'the_content', '<!-- wp:podgagement/reviews /-->' );
		$this->assertStringContainsString( 'alert(1)', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'SHORTCODE RAN', $html );

		$formats = Reviews::formats( $this->review( '1', '2026-01-01', array( 'title' => $bad, 'content' => $bad ) ), self::POD_A );
		foreach ( array( 'html', 'block' ) as $format ) {
			$output = apply_filters( 'the_content', $formats[ $format ] );
			$this->assertStringNotContainsString( '<script>', $output );
			$this->assertStringNotContainsString( 'SHORTCODE RAN', $output );
		}
	}

	public function test_copied_quote_is_a_valid_block() {
		$blocks = parse_blocks( Reviews::formats( $this->review( '1', '2026-01-01' ), self::POD_A )['block'] );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/quote', $blocks[0]['blockName'] );
		$this->assertSame( array( 'core/paragraph', 'core/paragraph', 'core/paragraph' ), wp_list_pluck( $blocks[0]['innerBlocks'], 'blockName' ) );
	}

	public function test_copied_review_cannot_run_shortcodes_after_an_editor_saves_it() {
		$review = $this->review( '1', '2026-01-01', array( 'title' => '[caption]x[/caption]', 'content' => 'Nice [gallery] &#91;gallery&#93; 10/10 [ ok ]', 'author' => array( 'name' => '&#91;audio&#93;' ) ) );
		foreach ( Podgagement\Reviews::formats( $review, self::POD_A ) as $name => $copied ) {
			if ( 'shortcode' !== $name ) {
				// The block editor decodes entities in HTML when it saves.
				$saved = in_array( $name, array( 'html', 'block' ), true ) ? html_entity_decode( $copied ) : $copied;
				$this->assertDoesNotMatchRegularExpression( '/' . get_shortcode_regex() . '/', $saved, $name );
			}
		}
	}

	public function test_handles_a_review_with_almost_nothing() {
		$html = Reviews::html( array( 'id' => 'x', 'rating' => null, 'tags' => array(), 'shareUrl' => '' ) );
		$this->assertStringContainsString( 'Anonymous', $html );
		$this->assertStringNotContainsString( 'stars', $html );
	}

	public function test_shortens_long_reviews() {
		$html = do_shortcode( '[podgagement_reviews max_words="2"]' );
		$this->assertStringContainsString( 'First line… <a', $html );
		$this->assertStringContainsString( 'of the review by Author 1', $html );
	}

	public function test_rating_and_stats() {
		$html = do_shortcode( '[podgagement_rating countries="yes"]' );
		$this->assertStringContainsString( '<strong>4.8</strong>', $html );
		$this->assertStringContainsString( '1,284 ratings in 46 countries', $html );
		$this->assertSame( 'Over 1,284 ratings', do_shortcode( 'Over [podgagement_stat stat="ratings"] ratings' ) );
	}

	public function test_problems_show_only_to_people_who_can_fix_them() {
		$shortcodes = array(
			'[podgagement_rating podcast="' . self::POD_B . '"]',
			'[podgagement_rating podcast="' . self::POD_C . '"]',
			'[podgagement_reviews podcast="' . self::POD_C . '"]',
			'[podgagement_button page="feedback"]',
			'[podgagement_button page="sponsor"]',
			// Turned off here, so it mustn't quietly link to the default podcast.
			'[podgagement_button podcast="' . self::POD_C . '"]',
			'[podgagement_widget id="nope"]',
			'[podgagement_widget id="' . str_repeat( 'f', 24 ) . '"]',
			'[podgagement_review]',
		);
		foreach ( $shortcodes as $shortcode ) {
			$this->be( '' );
			$this->assertSame( '', do_shortcode( $shortcode ), $shortcode );
			$this->be( 'author' );
			$this->assertStringContainsString( 'podgagement-problem', do_shortcode( $shortcode ), $shortcode );
		}
	}

	public function test_a_widget_needs_only_its_id() {
		// No connection either: this is what visitors' browsers load.
		Options::delete_connection();
		$id = str_repeat( '9', 24 );
		foreach ( array( 'reviews' => 'pg-reviews-widget', 'socialProof' => 'pg-social-proof', 'rankings' => 'pg-rankings', 'love' => 'pg-love', 'feedback' => 'pg-feedback' ) as $type => $class ) {
			Podgagement\Repository::flush();
			$this->public_widget( $id, $type );
			$this->assertSame( '<div class="' . $class . '" data-widget-id="' . $id . '"></div>', do_shortcode( '[podgagement_widget id="' . $id . '"]' ) );
		}
	}

	public function test_a_widget_is_looked_up_once_and_survives_podgagement_being_down() {
		$id = str_repeat( '9', 24 );
		$this->public_widget( $id, 'rankings' );
		$html = do_shortcode( '[podgagement_widget id="' . $id . '"]' );
		do_shortcode( '[podgagement_widget id="' . $id . '"]' );
		$this->assertSame( array( "GET /api/v2/widgets/$id" ), $this->requests );
		$this->assertArrayNotHasKey( 'Authorization', isset( $this->last_args['headers'] ) ? $this->last_args['headers'] : array() );

		$this->answers[ "/api/v2/widgets/$id" ] = array( 503, 'unavailable' );
		Podgagement\Repository::refresh( 'widget', array( 'id' => $id ) );
		$this->assertSame( $html, do_shortcode( '[podgagement_widget id="' . $id . '"]' ) );
	}

	public function test_a_text_link_widget_can_change_its_words() {
		$id = str_repeat( '9', 24 );
		$this->public_widget( $id, 'love', array( 'podcastId' => self::POD_C, 'love' => array( 'mode' => 'link', 'label' => 'Rate & review' ) ) );
		$link = 'love/' . self::POD_C . '?pg-love-widget=' . $id;
		$this->assertStringContainsString( $link . '">Rate &amp; review</a>', do_shortcode( '[podgagement_widget id="' . $id . '"]' ) );
		$this->assertStringContainsString( $link . '">Say hi</a>', do_shortcode( '[podgagement_widget id="' . $id . '" label="Say hi"]' ) );
	}

	public function test_button_opens_a_popup_only_where_one_exists() {
		$this->assertStringContainsString( 'lovethepodcast.com/notes?pg-love=' . self::POD_A, do_shortcode( '[podgagement_button]' ) );
		$this->assertStringContainsString( 'href="https://lovethepodcast.com/notes"', do_shortcode( '[podgagement_button popup="no"]' ) );
		$this->assertStringContainsString( 'href="https://followthepodcast.com/notes"', do_shortcode( '[podgagement_button page="follow"]' ) );
	}

	public function test_every_block_renders() {
		$id     = str_repeat( '9', 24 );
		$review = str_repeat( '1', 24 );
		$this->answers[ '/podcasts/' . self::POD_A . '/reviews/' . $review ] = $this->review( '1', '2026-01-01' );
		$blocks = array(
			'<!-- wp:podgagement/widget {"widgetId":"' . $id . '","widgetType":"rankings"} /-->' => 'class="pg-rankings"',
			'<!-- wp:podgagement/reviews {"layout":"list","showDate":false} /-->' => 'podgagement-reviews--list',
			'<!-- wp:podgagement/review {"reviewId":"' . $review . '"} /-->'      => 'Author 1',
			'<!-- wp:podgagement/rating {"textColor":"contrast"} /-->'             => 'has-contrast-color',
			'<!-- wp:podgagement/button {"page":"follow","label":"Go &amp; listen","align":"center"} /-->' => '>Go &amp; listen</a>',
		);
		foreach ( $blocks as $block => $expected ) {
			$this->assertStringContainsString( $expected, do_blocks( $block ) );
		}
		$this->assertStringNotContainsString( 'pg-review-date', do_blocks( '<!-- wp:podgagement/reviews {"showDate":false} /-->' ) );
	}

	public function test_review_address_becomes_an_embed() {
		$this->assertStringContainsString( 'data-review-id="' . str_repeat( '1', 24 ) . '"', $GLOBALS['wp_embed']->run_shortcode( '[embed]https://app.podgagement.test/reviews/' . str_repeat( '1', 24 ) . '[/embed]' ) );
		$this->assertStringContainsString( 'src="https://app.podgagement.test/wrapped/notes/2026/embed"', $GLOBALS['wp_embed']->run_shortcode( '[embed]https://app.podgagement.test/wrapped/notes/2026[/embed]' ) );
	}

	public function test_sidebar_widget_choice_survives_being_saved_twice() {
		$id = str_repeat( '9', 24 );
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array( 'widgets' => array( array( 'id' => $id, 'podcastId' => self::POD_A, 'title' => 'Form', 'type' => 'love', 'love' => array( 'mode' => 'inline', 'label' => 'Rate' ), 'embed' => array( 'widgetCode' => '<div></div>' ) ) ) );
		$widget = new Podgagement\Saved_Widget();
		$once   = $widget->update( array( 'title' => '', 'widget_id' => $id ), array() );
		$this->assertSame( $id, $once['widget']['id'] );
		$this->assertSame( $once, $widget->update( $once, array() ) );
		$this->assertSame( array(), $widget->update( array( 'widget_id' => '' ), $once )['widget'] );
	}

	public function test_sidebar_widgets() {
		ob_start();
		the_widget( 'Podgagement\Reviews_Widget', array( 'title' => 'Kind words', 'count' => 2 ) );
		the_widget( 'Podgagement\Saved_Widget', array( 'widget' => array( 'type' => 'love', 'id' => str_repeat( '9', 24 ) ) ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Kind words', $html );
		$this->assertStringContainsString( 'Author 1', $html );
		$this->assertStringContainsString( 'class="pg-love"', $html );
	}
}
