<?php
/**
 * A second copy of the plugin, in another folder, while one is already running.
 * Without care, loading, activating, or deleting it is a fatal error.
 *
 * The test bootstrap has already loaded the plugin, so loading podgagement.php
 * again is what WordPress does with a second copy.
 *
 * @package Podgagement
 */

class Podgagement_Duplicate_Test extends WP_UnitTestCase {

	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_loading_a_second_copy_declares_nothing_and_prints_nothing() {
		ob_start();
		require PODGAGEMENT_FILE;
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_activating_a_second_copy_explains_instead_of_failing() {
		require PODGAGEMENT_FILE;
		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'Another copy of Podgagement, in the “podgagement” folder, is already active.' );
		do_action( 'activate_' . plugin_basename( PODGAGEMENT_FILE ) );
	}

	public function test_both_active_shows_a_notice_on_the_plugins_screen() {
		require PODGAGEMENT_FILE;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		set_current_screen( 'plugins' );
		$this->assertStringContainsString( 'Another copy of Podgagement', $this->notices() );

		set_current_screen( 'dashboard' );
		$this->assertStringNotContainsString( 'Another copy of Podgagement', $this->notices() );
	}

	public function test_deleting_a_second_copy_keeps_the_running_copys_settings() {
		update_option( 'podgagement_settings', array( 'podcasts' => array( 'aaaaaaaaaaaaaaaaaaaaaaaa' ) ) );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( PODGAGEMENT_FILE ) );
		}
		require PODGAGEMENT_DIR . 'uninstall.php';
		$this->assertSame( array( 'podcasts' => array( 'aaaaaaaaaaaaaaaaaaaaaaaa' ) ), get_option( 'podgagement_settings' ) );
	}

	private function notices() {
		ob_start();
		do_action( 'admin_notices' );
		return ob_get_clean();
	}
}
