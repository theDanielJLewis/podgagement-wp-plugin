<?php
/**
 * Shared test setup.
 *
 * @package Podgagement
 */

use Podgagement\Options;

/**
 * A site connected to a pretend Podgagement.
 */
abstract class Podgagement_TestCase extends WP_UnitTestCase {

	const POD_A = 'aaaaaaaaaaaaaaaaaaaaaaaa';
	const POD_B = 'bbbbbbbbbbbbbbbbbbbbbbbb';
	const POD_C = 'cccccccccccccccccccccccc';
	const KEY   = 'pgk_test_key_for_phpunit';

	/**
	 * Answers by route: an array of data, or [status, error code].
	 *
	 * @var array
	 */
	protected $answers = array();

	/**
	 * Every request sent, as "METHOD route?query".
	 *
	 * @var string[]
	 */
	protected $requests = array();

	/**
	 * Arguments of every request.
	 *
	 * @var array[]
	 */
	protected $sent = array();

	/**
	 * Arguments of the last request.
	 *
	 * @var array
	 */
	protected $last_args = array();

	/**
	 * Connect and turn on two podcasts.
	 */
	public function set_up() {
		parent::set_up();
		$this->answers = array(
			'/me'                                       => array(
				'user'   => array( 'firstName' => 'Sam', 'lastName' => 'Rivers' ),
				'apiKey' => array( 'scopes' => array( 'read' ) ),
			),
			'/podcasts'                                 => array(
				'podcasts' => array(
					$this->podcast( self::POD_A, 'Field Notes', array( 'globalAverageRating' => 4.83, 'ratings' => 1284, 'countries' => 46 ) ),
					$this->podcast( self::POD_B, 'Second Act', array( 'globalAverageRating' => 0, 'ratings' => 0 ) ),
					$this->podcast( self::POD_C, 'Not Enabled' ),
				),
			),
			'/podcasts/' . self::POD_A . '/reviews'     => array(
				'reviews' => array( $this->review( '1', '2026-01-01' ), $this->review( '2', '2026-03-01', array( 'rating' => 4 ) ) ),
				'page'    => array( 'total' => 2, 'nextCursor' => null ),
			),
			'/podcasts/' . self::POD_B . '/reviews'     => array(
				'reviews' => array( $this->review( '3', '2026-02-01' ) ),
				'page'    => array( 'total' => 1, 'nextCursor' => null ),
			),
			'/podcasts/' . self::POD_A . '/landing-pages' => array(
				'love'     => array( 'url' => 'https://lovethepodcast.com/notes' ),
				'follow'   => array( 'url' => 'https://followthepodcast.com/notes' ),
				'feedback' => array( 'available' => false ),
				'sponsor'  => array( 'available' => true, 'url' => 'https://app.podgagement.test/sponsor/notes', 'enabled' => true, 'visibility' => 'private', 'opensForEveryone' => false ),
			),
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		Options::save_connection( self::KEY, array( 'source' => 'key' ) );
		Options::update_settings( array( 'podcasts' => array( self::POD_A, self::POD_B ) ) );
	}

	/**
	 * Build a podcast.
	 */
	protected function podcast( $id, $title, $stats = array() ) {
		return array( 'id' => $id, 'title' => $title, 'accountId' => $id, 'role' => 'owner', 'status' => 'active', 'engagementStats' => $stats );
	}

	/**
	 * Build a review.
	 */
	protected function review( $n, $date, $changes = array() ) {
		return array_merge(
			array(
				'id'          => str_repeat( $n, 24 ),
				'platform'    => 'applepodcasts',
				'rating'      => 5,
				'title'       => "Title $n",
				'content'     => "First line $n\n\nSecond line $n",
				'author'      => array( 'name' => "Author $n" ),
				'countryCode' => 'ca',
				'date'        => $date . 'T12:00:00.000Z',
				'tags'        => array(),
				'shareUrl'    => "https://app.podgagement.test/reviews/$n",
			),
			$changes
		);
	}

	/**
	 * Answer for a saved widget, as visitors' browsers get it.
	 */
	protected function public_widget( $id, $type, $settings = array() ) {
		$widget = array_merge( array( '_id' => $id, 'type' => $type ), $settings );
		$this->answers[ "/api/v2/widgets/$id" ] = array( 'raw' => array( 200, array( 'success' => true, 'results' => array( $widget ) ) ) );
	}

	/**
	 * Stand in for the network.
	 */
	public function answer( $response, $args, $url ) {
		// API routes are recorded as "/podcasts"; others by path, as "/api/oauth/token".
		$route            = str_replace( array( 'https://app.podgagement.test/api/v3', 'https://app.podgagement.test' ), '', $url );
		$this->requests[] = $args['method'] . ' ' . $route;
		$this->sent[]     = $args;
		$this->last_args  = $args;
		$path             = strtok( $route, '?' );
		$answer           = isset( $this->answers[ $path ] ) ? $this->answers[ $path ] : array( 404, 'not_found' );
		if ( is_callable( $answer ) ) {
			$answer = $answer( $args );
		}
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}
		// OAuth endpoints answer plain JSON: array( 'raw' => array( status, body ) ).
		if ( isset( $answer['raw'] ) ) {
			return array(
				'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array() ),
				'body'     => wp_json_encode( $answer['raw'][1] ),
				'response' => array( 'code' => $answer['raw'][0], 'message' => '' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		$failed = isset( $answer[0] ) && is_int( $answer[0] );
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $failed && 429 === $answer[0] ? array( 'retry-after' => '30' ) : array() ),
			'body'     => wp_json_encode( $failed ? array( 'error' => array( 'code' => $answer[1], 'message' => 'Message from the API.' ) ) : array( 'data' => $answer ) ),
			'response' => array( 'code' => $failed ? $answer[0] : 200, 'message' => '' ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Act as someone with a role.
	 */
	protected function be( $role ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
	}
}
