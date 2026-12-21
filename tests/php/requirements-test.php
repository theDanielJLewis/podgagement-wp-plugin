<?php
/**
 * Requirements are checked before the plugin runs.
 *
 * @package Podgagement
 */

use Podgagement\Requirements;

class Podgagement_Requirements_Test extends WP_UnitTestCase {

	public function test_this_site_meets_every_requirement() {
		$this->assertSame( '', Requirements::missing() );
	}

	public function test_matches_the_plugin_and_readme_headers() {
		$plugin = get_file_data( PODGAGEMENT_FILE, array( 'php' => 'Requires PHP', 'wp' => 'Requires at least' ) );
		$readme = get_file_data( PODGAGEMENT_DIR . 'readme.txt', array( 'php' => 'Requires PHP', 'wp' => 'Requires at least' ) );
		$this->assertSame( array( 'php' => Requirements::PHP, 'wp' => Requirements::WP ), $plugin );
		$this->assertSame( array( 'php' => Requirements::PHP, 'wp' => Requirements::WP ), $readme );
	}

	public function test_finds_what_is_missing() {
		$this->assertSame( 'php', Requirements::missing( '7.3.33', '7.2', true ) );
		$this->assertSame( 'wp', Requirements::missing( '8.3.0', '6.5.5', true ) );
		$this->assertSame( 'sodium', Requirements::missing( '8.3.0', '6.6', false ) );
		$this->assertSame( '', Requirements::missing( '7.4.0', '6.6', true ) );
		// A release candidate counts as its release, as it does for WordPress.
		$this->assertSame( '', Requirements::missing( '7.4.0', '6.6-RC1', true ) );
	}

	public function test_explains_each_problem() {
		$this->assertStringContainsString( 'PHP 7.4 or later', Requirements::message( 'php' ) );
		$this->assertStringContainsString( 'WordPress 6.6 or later', Requirements::message( 'wp' ) );
		$this->assertStringContainsString( 'Sodium', Requirements::message( 'sodium' ) );
	}

	public function test_notice_is_for_admins_on_the_plugins_screen() {
		set_current_screen( 'plugins' );
		$this->assertSame( '', $this->notice() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'Podgagement isn’t running', $this->notice() );

		set_current_screen( 'edit-post' );
		$this->assertSame( '', $this->notice() );
	}

	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function notice() {
		ob_start();
		Requirements::notice( 'php' );
		return ob_get_clean();
	}
}
