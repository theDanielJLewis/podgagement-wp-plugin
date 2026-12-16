<?php
/**
 * The key, the cache, and REST permissions.
 *
 * @package Podgagement
 */

use Podgagement\Client;
use Podgagement\Connect;
use Podgagement\Options;
use Podgagement\Repository;

class Podgagement_Connection_Test extends Podgagement_TestCase {

	private function expire_cache() {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_podgagement\_%'" ) as $name ) {
			$name  = str_replace( '_transient_', '', $name );
			$entry = get_transient( $name );
			if ( isset( $entry['until'] ) ) {
				$entry['until'] = 1;
				set_transient( $name, $entry, DAY_IN_SECONDS );
			}
		}
	}

	public function test_key_is_encrypted_and_sent_only_as_a_bearer_token() {
		$this->assertStringNotContainsString( self::KEY, wp_json_encode( get_option( Options::CONNECTION ) ) );
		$this->assertSame( self::KEY, Options::api_key() );
		Repository::podcasts();
		$this->assertSame( 'Bearer ' . self::KEY, $this->last_args['headers']['Authorization'] );
		$this->assertSame( 0, $this->last_args['redirection'] );
		$this->assertStringNotContainsString( self::KEY, implode( $this->requests ) );
	}

	public function test_key_is_unreadable_after_salts_change() {
		add_filter( 'salt', static function () { return 'different'; } );
		$this->assertSame( '', Options::api_key() );
		$this->be( 'administrator' );
		$this->assertTrue( rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/settings' ) )->get_data()['connection']['unreadable'] );
	}

	public function test_rejects_a_bad_key_and_keeps_the_old_one() {
		$this->assertWPError( Connect::use_key( 'not-a-key' ) );
		$this->answers['/me'] = array( 401, 'unauthorized' );
		$this->assertWPError( Connect::use_key( 'pgk_another_key_here' ) );
		$this->assertSame( self::KEY, Options::api_key() );
	}

	public function test_visitors_get_saved_copies_when_podgagement_is_down() {
		$first = do_shortcode( '[podgagement_reviews]' );
		$sent  = count( $this->requests );
		do_shortcode( '[podgagement_reviews]' );
		$this->assertCount( $sent, $this->requests );

		$this->expire_cache();
		$this->answers[ '/podcasts/' . self::POD_A . '/reviews' ] = new WP_Error( 'http_request_failed', 'timed out' );
		$this->assertSame( $first, do_shortcode( '[podgagement_reviews]' ) );
		// The refresh happens in the background, not while the visitor waits.
		$this->assertCount( $sent, $this->requests );
		$this->assertNotFalse( has_action( Repository::REFRESH_HOOK ) );
		$job = current( array_filter( _get_cron_array(), static function ( $jobs ) { return isset( $jobs[ Repository::REFRESH_HOOK ] ); } ) );
		$job = current( $job[ Repository::REFRESH_HOOK ] );
		do_action_ref_array( Repository::REFRESH_HOOK, $job['args'] );
		$this->assertGreaterThan( $sent, count( $this->requests ) );
		$this->assertSame( $first, do_shortcode( '[podgagement_reviews]' ) );
	}

	public function test_deleted_reviews_disappear() {
		$review = str_repeat( '1', 24 );
		$path   = '/podcasts/' . self::POD_A . '/reviews/' . $review;
		$this->answers[ $path ] = $this->review( '1', '2026-01-01' );
		$this->assertStringContainsString( 'Author 1', do_shortcode( "[podgagement_review id='$review']" ) );
		$this->answers[ $path ] = array( 404, 'not_found' );
		Repository::refresh( 'review', array( 'id' => $review, 'podcast' => self::POD_A ) );
		$this->assertSame( '', do_shortcode( "[podgagement_review id='$review']" ) );
	}

	public function test_failures_are_not_retried_on_every_visit() {
		$this->answers[ '/podcasts/' . self::POD_A . '/reviews' ] = new WP_Error( 'http_request_failed', 'timed out' );
		do_shortcode( '[podgagement_reviews]' );
		do_shortcode( '[podgagement_reviews]' );
		$this->assertCount( 1, $this->requests );
	}

	public function test_waits_after_being_rate_limited() {
		$this->answers['/podcasts'] = array( 429, 'rate_limited' );
		$this->assertWPError( Client::get( '/podcasts' ) );
		$this->assertWPError( Client::get( '/me' ) );
		$this->assertCount( 1, $this->requests );
	}

	public function test_notices_a_revoked_key() {
		$this->answers['/podcasts'] = array( 401, 'unauthorized' );
		Repository::podcasts( true );
		$this->assertTrue( Options::connection()['invalid'] );
		$this->assertSame( self::KEY, Options::api_key() );
	}

	public function test_rest_permissions() {
		$routes = array(
			array( 'GET', '/settings', 'administrator' ),
			array( 'POST', '/settings', 'administrator' ),
			array( 'POST', '/connection', 'administrator' ),
			array( 'DELETE', '/connection', 'administrator' ),
			array( 'GET', '/reviews', 'contributor' ),
			array( 'GET', '/widgets', 'contributor' ),
			array( 'GET', '/pages', 'contributor' ),
			array( 'POST', '/refresh', 'contributor' ),
			array( 'GET', '/reviews/' . str_repeat( '1', 24 ), 'contributor' ),
		);
		foreach ( $routes as list( $method, $path, $role ) ) {
			$request = new WP_REST_Request( $method, '/podgagement/v1' . $path );
			$request->set_param( 'key', 'pgk_another_key_here' );
			$this->be( '' );
			$this->assertSame( 401, rest_do_request( $request )->get_status(), "$method $path" );
			$this->be( 'administrator' === $role ? 'editor' : 'subscriber' );
			$this->assertSame( 403, rest_do_request( $request )->get_status(), "$method $path" );
		}
	}

	public function test_rest_never_returns_the_key_or_other_podcasts() {
		$this->be( 'administrator' );
		$settings = wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/settings' ) )->get_data() );
		$this->assertStringNotContainsString( self::KEY, $settings );
		$request = new WP_REST_Request( 'GET', '/podgagement/v1/reviews' );
		$request->set_param( 'podcast', self::POD_C );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );
	}

	public function test_search_passes_filters_and_cursor() {
		$this->be( 'author' );
		$request = new WP_REST_Request( 'GET', '/podgagement/v1/reviews' );
		$request->set_query_params( array( 'search' => 'walk & talk', 'rating' => 5, 'cursor' => 'abc', 'sort' => 'highest' ) );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( 'Author 1', $data['reviews'][0]['author'] );
		$this->assertStringContainsString( 'search=walk%20%26%20talk', end( $this->requests ) );
		$this->assertStringContainsString( 'cursor=abc', end( $this->requests ) );
		$this->assertStringContainsString( 'sortBy=rating', end( $this->requests ) );
	}

	public function test_widget_shortcodes_survive_awkward_labels() {
		$id = str_repeat( '9', 24 );
		$this->answers[ '/podcasts/' . self::POD_A . '/widgets' ] = array(
			'widgets' => array(
				array( 'id' => $id, 'podcastId' => self::POD_A, 'type' => 'love', 'title' => 'Link', 'love' => array( 'mode' => 'link', 'label' => 'Rate "us" [now]' ), 'embed' => array( 'widgetCode' => '<a></a>' ) ),
			),
		);
		$this->be( 'author' );
		$widgets = rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/widgets' ) )->get_data();
		$this->assertSame( '[podgagement_widget id="' . $id . '"]', $widgets[0]['shortcode'] );
		$this->public_widget( $id, 'love', array( 'podcastId' => self::POD_A, 'love' => array( 'mode' => 'link', 'label' => 'Rate "us" [now]' ) ) );
		$this->assertStringContainsString( '>Rate &quot;us&quot; [now]</a>', do_shortcode( $widgets[0]['shortcode'] ) );
	}
}
