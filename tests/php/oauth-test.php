<?php
/**
 * Connecting with OAuth: discovery, registration, approval, refresh, revocation.
 *
 * @package Podgagement
 */

use Podgagement\Client;
use Podgagement\Connect;
use Podgagement\OAuth;
use Podgagement\Options;

/**
 * Thrown instead of redirecting, so tests can see where a redirect goes.
 */
class Podgagement_Redirect extends Exception {}

class Podgagement_OAuth_Test extends Podgagement_TestCase {

	const APP = 'https://app.podgagement.test';

	public function set_up() {
		parent::set_up();
		Options::delete_connection();
		$this->answers['/.well-known/oauth-authorization-server'] = array( 'raw' => array( 200, $this->metadata() ) );
		$this->answers['/api/oauth/register']                     = array(
			'raw' => array(
				201,
				array(
					'client_id'     => 'pgc_site',
					'client_secret' => 'pgs_secret',
				),
			),
		);
		$this->answers['/api/oauth/token']                        = array( 'raw' => array( 200, $this->tokens( 'pgo_first', 'pgr_refresh' ) ) );
		$this->answers['/api/oauth/revoke']                       = array( 'raw' => array( 200, array() ) );
		$this->be( 'administrator' );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new Podgagement_Redirect( $location );
			}
		);
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function metadata( $changes = array() ) {
		return array_merge(
			array(
				'issuer'                           => self::APP,
				'authorization_endpoint'           => self::APP . '/oauth/authorize',
				'token_endpoint'                   => self::APP . '/api/oauth/token',
				'registration_endpoint'            => self::APP . '/api/oauth/register',
				'revocation_endpoint'              => self::APP . '/api/oauth/revoke',
				'code_challenge_methods_supported' => array( 'S256' ),
				'response_types_supported'         => array( 'code' ),
				'authorization_response_iss_parameter_supported' => true,
			),
			$changes
		);
	}

	private function tokens( $access, $refresh = null, $expires_in = 3600 ) {
		return array_filter(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => $expires_in,
				'refresh_token' => $refresh,
				'scope'         => 'read',
			)
		);
	}

	/** Run a step that ends in a redirect, and return where it went. */
	private function redirected( callable $step ) {
		try {
			$step();
		} catch ( Podgagement_Redirect $redirect ) {
			return $redirect->getMessage();
		}
		$this->fail( 'Expected a redirect.' );
	}

	/** Press Connect, and return the authorization URL's query. */
	private function start() {
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'podgagement_connect' );
		$url                  = $this->redirected( array( Connect::class, 'start' ) );
		$this->assertStringStartsWith( self::APP . '/oauth/authorize?', $url );
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return $query;
	}

	/** Come back from the approval page, and return the result shown. */
	private function finish( array $query ) {
		$_GET = array_merge( array( 'page' => 'podgagement' ), $query );
		$url  = $this->redirected( array( Connect::class, 'finish' ) );
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $result );
		return $result['podgagement_result'];
	}

	/** The form fields and Authorization header of the last request to a path. */
	private function sent_to( $path ) {
		foreach ( array_reverse( $this->requests, true ) as $index => $request ) {
			if ( false !== strpos( $request, $path ) ) {
				$args = $this->sent[ $index ];
				wp_parse_str( is_string( $args['body'] ) ? $args['body'] : '', $form );
				return array( $form, isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '', $args );
			}
		}
		$this->fail( "Nothing was sent to $path." );
	}

	private function connect() {
		$query = $this->start();
		return $this->finish(
			array(
				'state' => $query['state'],
				'code'  => 'the-code',
				'iss'   => self::APP,
			)
		);
	}

	public function test_uses_only_a_server_it_can_trust() {
		$this->assertSame( self::APP . '/api/oauth/token', OAuth::server()['token_endpoint'] );

		foreach ( array(
			array( 'issuer' => 'https://evil.test' ),
			array( 'token_endpoint' => 'https://evil.test/token' ),
			array( 'authorization_endpoint' => self::APP . '.evil.test/authorize' ),
			array( 'code_challenge_methods_supported' => array( 'plain' ) ),
		) as $bad ) {
			delete_transient( OAuth::DISCOVERY );
			$this->answers['/.well-known/oauth-authorization-server'] = array( 'raw' => array( 200, $this->metadata( $bad ) ) );
			$this->assertNull( OAuth::server(), wp_json_encode( $bad ) );
		}

		// A good answer is kept.
		$this->answers['/.well-known/oauth-authorization-server'] = array( 'raw' => array( 200, $this->metadata() ) );
		$this->assertNotNull( OAuth::server() );
		$sent = count( $this->requests );
		$this->assertNotNull( OAuth::server() );
		$this->assertCount( $sent, $this->requests );
	}

	public function test_contacts_nobody_until_someone_connects() {
		// Forget scripts that other tests left on the page.
		$GLOBALS['wp_scripts'] = null;
		$this->requests        = array();
		$settings              = rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/settings' ) )->get_data();
		$this->assertFalse( $settings['connected'] );
		$this->assertStringContainsString( 'action=podgagement_connect', $settings['connectUrl'] );
		Podgagement\Blocks::script_data();
		Connect::finish();
		ob_start();
		do_action( 'admin_notices' );
		Podgagement\Placements::add_to_footer();
		do_shortcode( '[podgagement_reviews][podgagement_rating][podgagement_button]' );
		( new Podgagement\Saved_Widget() )->form( array() );
		ob_end_clean();
		Podgagement\Embeds::enqueue_everywhere();
		$this->assertFalse( wp_script_is( Podgagement\Embeds::HANDLE, 'enqueued' ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_says_when_podgagement_cannot_be_reached_and_tries_again() {
		$good = $this->answers['/.well-known/oauth-authorization-server'];
		$this->answers['/.well-known/oauth-authorization-server'] = array( 404, 'not_found' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'podgagement_connect' );
		$this->assertStringContainsString( 'podgagement_result=unavailable', $this->redirected( array( Connect::class, 'start' ) ) );
		$this->answers['/.well-known/oauth-authorization-server'] = $good;
		$this->start();
	}

	public function test_registers_once_and_sends_a_pkce_request() {
		$query = $this->start();
		list( , , $args ) = $this->sent_to( '/api/oauth/register' );
		$registration     = json_decode( $args['body'], true );
		$this->assertSame( array( admin_url( 'admin.php?page=podgagement' ) ), $registration['redirect_uris'] );
		$this->assertSame( 'client_secret_basic', $registration['token_endpoint_auth_method'] );
		$this->assertStringNotContainsString( 'pgs_secret', wp_json_encode( get_option( OAuth::CLIENT ) ) );

		$this->assertSame( 'code', $query['response_type'] );
		$this->assertSame( 'pgc_site', $query['client_id'] );
		$this->assertSame( admin_url( 'admin.php?page=podgagement' ), $query['redirect_uri'] );
		$this->assertSame( 'S256', $query['code_challenge_method'] );
		$this->assertMatchesRegularExpression( '/^[\w-]{43}$/', $query['code_challenge'] );

		$this->start();
		$this->assertCount( 1, preg_grep( '#/api/oauth/register#', $this->requests ) );
	}

	public function test_connecting_saves_encrypted_tokens_and_turns_on_the_approved_podcasts() {
		Options::update_settings( array( 'podcasts' => array( self::POD_B ) ) );
		$query  = $this->start();
		$result = $this->finish(
			array(
				'state' => $query['state'],
				'code'  => 'the-code',
				'iss'   => self::APP,
			)
		);
		$this->assertSame( 'connected', $result );

		list( $form, $auth ) = $this->sent_to( '/api/oauth/token' );
		$this->assertSame( 'Basic ' . base64_encode( 'pgc_site:pgs_secret' ), $auth );
		$this->assertSame( 'authorization_code', $form['grant_type'] );
		$this->assertSame( 'the-code', $form['code'] );
		$this->assertSame( $query['code_challenge'], rtrim( strtr( base64_encode( hash( 'sha256', $form['code_verifier'], true ) ), '+/', '-_' ), '=' ) );

		$this->assertSame( 'oauth', Options::connection()['source'] );
		$this->assertSame( 'Sam Rivers', Options::connection()['account'] );
		$stored = wp_json_encode( get_option( Options::CONNECTION ) );
		$this->assertStringNotContainsString( 'pgo_first', $stored );
		$this->assertStringNotContainsString( 'pgr_refresh', $stored );
		$this->assertSame( 'Bearer pgo_first', $this->last_args['headers']['Authorization'] );
		// Everything the token reaches, the earlier choice first.
		$this->assertSame( array( self::POD_B, self::POD_A, self::POD_C ), Options::settings()['podcasts'] );
	}

	public function test_refuses_answers_it_did_not_ask_for() {
		$query = $this->start();
		$this->assertSame( 'expired', $this->finish( array( 'state' => 'forged', 'code' => 'x', 'iss' => self::APP ) ) );

		// A state works once.
		$this->assertSame( 'cancelled', $this->finish( array( 'state' => $query['state'], 'error' => 'access_denied', 'iss' => self::APP ) ) );
		$this->assertSame( 'expired', $this->finish( array( 'state' => $query['state'], 'code' => 'x', 'iss' => self::APP ) ) );

		$query = $this->start();
		$this->assertSame( 'failed', $this->finish( array( 'state' => $query['state'], 'code' => 'x', 'iss' => 'https://evil.test' ) ) );
		$query = $this->start();
		$this->assertSame( 'failed', $this->finish( array( 'state' => $query['state'], 'code' => 'x' ) ) );
		$this->assertNotContains( 'POST /api/oauth/token', $this->requests );

		$query = $this->start();
		$this->assertSame( 'cancelled', $this->finish( array( 'state' => $query['state'], 'error' => 'access_denied', 'iss' => self::APP ) ) );

		$query = $this->start();
		$this->answers['/api/oauth/token'] = array( 'raw' => array( 400, array( 'error' => 'invalid_grant' ) ) );
		$this->assertSame( 'failed', $this->finish( array( 'state' => $query['state'], 'code' => 'x', 'iss' => self::APP ) ) );
		$this->assertFalse( Options::is_connected() );
	}

	public function test_refreshes_an_expiring_access_token_before_using_it() {
		$this->connect();
		Client::get( '/podcasts' );
		$this->assertSame( 'Bearer pgo_first', $this->last_args['headers']['Authorization'] );

		$connection            = Options::connection();
		$connection['expires'] = time() + 30;
		update_option( Options::CONNECTION, $connection );
		$this->answers['/api/oauth/token'] = array( 'raw' => array( 200, $this->tokens( 'pgo_second' ) ) );
		Client::get( '/podcasts' );

		list( $form ) = $this->sent_to( '/api/oauth/token' );
		$this->assertSame( array( 'grant_type' => 'refresh_token', 'refresh_token' => 'pgr_refresh' ), $form );
		$this->assertSame( 'Bearer pgo_second', $this->last_args['headers']['Authorization'] );
		// The refresh token stays when a new one isn't sent.
		$this->assertSame( 'pgr_refresh', Options::refresh_token() );
	}

	public function test_refreshes_and_retries_once_when_the_api_refuses_the_token() {
		$this->connect();
		$this->answers['/api/oauth/token'] = array( 'raw' => array( 200, $this->tokens( 'pgo_second' ) ) );
		$this->answers['/podcasts']        = function ( $args ) {
			return 'Bearer pgo_second' === $args['headers']['Authorization'] ? array( 'podcasts' => array() ) : array( 401, 'unauthorized' );
		};
		$this->assertSame( array( 'podcasts' => array() ), Client::get( '/podcasts' ) );
		$this->assertArrayNotHasKey( 'invalid', Options::connection() );
	}

	public function test_a_revoked_grant_asks_for_a_new_connection() {
		$this->connect();
		Options::update_tokens( Options::connection_id(), $this->tokens( 'pgo_old', null, 60 ) );
		$connection            = Options::connection();
		$connection['expires'] = time() - 1;
		update_option( Options::CONNECTION, $connection );
		$this->answers['/api/oauth/token'] = array( 'raw' => array( 400, array( 'error' => 'invalid_grant' ) ) );

		$this->assertWPError( Client::get( '/podcasts' ) );
		$this->assertTrue( Options::connection()['invalid'] );
		$this->assertNotContains( 'GET /podcasts', array_slice( $this->requests, -1 ) );
		$this->assertTrue( rest_do_request( new WP_REST_Request( 'GET', '/podgagement/v1/settings' ) )->get_data()['connection']['invalid'] );
	}

	public function test_a_deleted_client_registers_again() {
		$this->connect();
		$this->answers['/api/oauth/token'] = array( 'raw' => array( 401, array( 'error' => 'invalid_client' ) ) );
		$this->assertWPError( OAuth::bearer( true ) );
		$this->assertFalse( get_option( OAuth::CLIENT ) );
		$this->start();
		$this->assertCount( 2, preg_grep( '#/api/oauth/register#', $this->requests ) );
	}

	public function test_cancelling_after_the_site_moves_keeps_the_connection() {
		$this->connect();
		$this->answers['/api/oauth/register'] = array( 'raw' => array( 201, array( 'client_id' => 'pgc_new', 'client_secret' => 'pgs_new' ) ) );
		update_option( 'siteurl', 'https://moved.example.org' );
		update_option( 'home', 'https://moved.example.org' );
		$query = $this->start();
		$this->assertSame( 'pgc_new', $query['client_id'] );
		$this->assertSame( 'cancelled', $this->finish( array( 'state' => $query['state'], 'error' => 'access_denied', 'iss' => self::APP ) ) );

		$this->answers['/api/oauth/token'] = array( 'raw' => array( 200, $this->tokens( 'pgo_second' ) ) );
		$this->assertSame( 'pgo_second', OAuth::bearer( true ) );
		list( , $auth ) = $this->sent_to( '/api/oauth/token' );
		$this->assertSame( 'Basic ' . base64_encode( 'pgc_site:pgs_secret' ), $auth );
	}

	/**
	 * Replace the connection the way another request would: in the database, while
	 * this request still remembers the old one.
	 */
	private function reconnect_elsewhere() {
		$mine = wp_cache_get( Options::CONNECTION, 'options' );
		Options::save_connection( 'pgk_connected_elsewhere', array( 'account' => 'Someone Else' ) );
		$theirs = Options::connection();
		wp_cache_set( Options::CONNECTION, $mine, 'options' );
		return $theirs;
	}

	public function test_a_late_refresh_leaves_a_newer_connection_alone() {
		foreach ( array(
			array( 200, $this->tokens( 'pgo_late' ) ),
			array( 400, array( 'error' => 'invalid_grant' ) ),
		) as $late ) {
			$this->answers['/api/oauth/token'] = array( 'raw' => array( 200, $this->tokens( 'pgo_first', 'pgr_refresh' ) ) );
			$this->connect();
			$theirs                            = null;
			$this->answers['/api/oauth/token'] = function () use ( $late, &$theirs ) {
				$theirs = $this->reconnect_elsewhere();
				return array( 'raw' => $late );
			};
			// It carries on with the new connection.
			$this->assertSame( 'pgk_connected_elsewhere', OAuth::bearer( true ) );
			wp_cache_delete( Options::CONNECTION, 'options' );
			$this->assertSame( $theirs, Options::connection() );
		}
	}

	public function test_a_late_refresh_does_not_undo_disconnecting() {
		$this->connect();
		$this->answers['/api/oauth/token'] = function () {
			$mine = wp_cache_get( Options::CONNECTION, 'options' );
			Options::delete_connection();
			wp_cache_set( Options::CONNECTION, $mine, 'options' );
			return array( 'raw' => array( 200, $this->tokens( 'pgo_late' ) ) );
		};
		$this->assertSame( '', OAuth::bearer( true ) );
		$this->assertFalse( Options::is_connected() );
	}

	public function test_a_late_refusal_does_not_blame_a_newer_connection() {
		Options::save_connection( self::KEY, array() );
		$this->answers['/podcasts'] = function () {
			$this->reconnect_elsewhere();
			return array( 401, 'unauthorized' );
		};
		$this->assertWPError( Client::get( '/podcasts' ) );
		wp_cache_delete( Options::CONNECTION, 'options' );
		$this->assertSame( 'Someone Else', Options::connection()['account'] );
		$this->assertArrayNotHasKey( 'invalid', Options::connection() );
	}

	public function test_temporary_failures_keep_the_connection() {
		$this->connect();
		$this->answers['/api/oauth/token'] = new WP_Error( 'http_request_failed', 'timed out' );
		$this->assertWPError( OAuth::bearer( true ) );
		$this->assertArrayNotHasKey( 'invalid', Options::connection() );
		$this->assertTrue( Options::is_connected() );
	}

	public function test_disconnecting_revokes_the_grant() {
		$this->connect();
		Connect::disconnect();
		list( $form, $auth ) = $this->sent_to( '/api/oauth/revoke' );
		$this->assertSame( 'pgr_refresh', $form['token'] );
		$this->assertSame( 'Basic ' . base64_encode( 'pgc_site:pgs_secret' ), $auth );
		$this->assertFalse( Options::is_connected() );
	}

	public function test_replacing_connections_revokes_only_grants() {
		$this->connect();
		$this->assertTrue( Connect::use_key( self::KEY ) );
		$this->assertContains( 'POST /api/oauth/revoke', $this->requests );
		$this->assertSame( 'key', Options::connection()['source'] );

		$this->requests = array();
		$this->connect();
		$this->assertNotContains( 'POST /api/oauth/revoke', $this->requests );
	}
}
