<?php
/**
 * Examples in Podgagement → Shortcodes.
 *
 * @package Podgagement
 */

use Podgagement\Shortcode_Docs;

/**
 * Shortcode examples.
 */
class Shortcode_Example_Test extends Podgagement_TestCase {

	private function example( $tag, $index = 0, $podcast = '' ) {
		$request = new WP_REST_Request( 'GET', "/podgagement/v1/shortcodes/$tag/$index" );
		$request->set_param( 'podcast', $podcast );
		return rest_do_request( $request );
	}

	private function widget( $digit, $type, $mode ) {
		return array( 'id' => str_repeat( $digit, 24 ), 'podcastId' => self::POD_A, 'type' => $type, $type => array( 'mode' => $mode, 'label' => 'Say [hi]' ) );
	}

	public function test_only_for_people_who_can_write_posts() {
		foreach ( array( '' => 401, 'subscriber' => 403, 'author' => 200 ) as $role => $status ) {
			$this->be( $role );
			$this->assertSame( $status, $this->example( 'podgagement_rating' )->get_status(), $role );
		}
	}

	public function test_leaves_the_default_podcast_out() {
		$this->be( 'author' );
		$this->assertSame( array( 'code' => '[podgagement_reviews]', 'missing' => false ), $this->example( 'podgagement_reviews' )->get_data() );
	}

	public function test_names_the_chosen_podcast_once() {
		$this->be( 'author' );
		$this->assertSame( '[podgagement_rating podcast="' . self::POD_A . '"]', $this->example( 'podgagement_rating', 0, self::POD_A )->get_data()['code'] );
		$this->assertSame( 2, substr_count( $this->example( 'podgagement_stat', 1, self::POD_A )->get_data()['code'], self::POD_A ) );
		foreach ( array_column( Shortcode_Docs::all(), 'examples', 'tag' )['podgagement_reviews'] as $index => $example ) {
			$this->assertSame( 1, substr_count( $this->example( 'podgagement_reviews', $index, self::POD_B )->get_data()['code'], 'podcast=' ), $example['code'] );
		}
		$this->assertSame( 404, $this->example( 'podgagement_rating', 0, self::POD_C )->get_status() );
		$this->assertSame( 404, $this->example( 'podgagement_rating', 99 )->get_status() );
	}

	public function test_uses_the_newest_review() {
		$this->be( 'author' );
		$id = str_repeat( '1', 24 );
		$data = $this->example( 'podgagement_review' )->get_data();
		$this->assertSame( '[podgagement_review id="' . $id . '"]', $data['code'] );
	}

	public function test_says_when_there_is_no_review() {
		$this->be( 'author' );
		$this->answers[ '/podcasts/' . self::POD_A . '/reviews' ] = array( 'reviews' => array(), 'page' => array( 'total' => 0, 'nextCursor' => null ) );
		$data = $this->example( 'podgagement_review' )->get_data();
		$this->assertTrue( $data['missing'] );
		$this->assertStringContainsString( 'REVIEW_ID', $data['code'] );
	}

	public function test_uses_the_first_widget_that_suits_the_example() {
		$this->be( 'author' );
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array(
			'widgets' => array( $this->widget( '7', 'feedback', 'floating' ), $this->widget( '8', 'love', 'link' ), $this->widget( '9', 'love', 'inline' ) ),
		);
		$saved = $this->example( 'podgagement_widget', 0 )->get_data();
		$this->assertSame( '[podgagement_widget id="' . str_repeat( '7', 24 ) . '"]', $saved['code'] );
		$link = $this->example( 'podgagement_widget', 1 )->get_data();
		$this->assertStringContainsString( 'id="' . str_repeat( '8', 24 ) . '"', $link['code'] );
	}

	public function test_says_when_there_is_no_widget() {
		$this->be( 'author' );
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array( 'widgets' => array() );
		foreach ( array( 0, 1 ) as $index ) {
			$data = $this->example( 'podgagement_widget', $index )->get_data();
			$this->assertTrue( $data['missing'] );
			$this->assertStringContainsString( 'WIDGET_ID', $data['code'] );
		}
	}
}
