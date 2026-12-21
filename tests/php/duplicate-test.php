<?php
/**
 * A second copy of the plugin, in another folder, while one is already running.
 * Without care, loading, activating, or deleting it is a fatal error.
 *
 * The test bootstrap has already loaded the plugin from its own folder. These
 * tests put a copy in a second folder and work with that, as WordPress would.
 *
 * @package Podgagement
 */

class Podgagement_Duplicate_Test extends WP_UnitTestCase {

	/**
	 * The copy's plugin file, relative to the plugins folder. Each test gets its own,
	 * because PHP includes a file only once with include_once, as activation does.
	 *
	 * @var string
	 */
	private $copy;

	public function set_up() {
		parent::set_up();
		$this->copy = 'podgagement-copy-' . strtolower( $this->getName() ) . '/podgagement.php';
		$folder     = WP_PLUGIN_DIR . '/' . dirname( $this->copy );
		if ( ! is_dir( $folder ) ) {
			mkdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}
		copy( PODGAGEMENT_FILE, WP_PLUGIN_DIR . '/' . $this->copy );
		copy( PODGAGEMENT_DIR . 'uninstall.php', $folder . '/uninstall.php' );
		wp_cache_delete( 'plugins', 'plugins' );
	}

	public function tear_down() {
		$folder = WP_PLUGIN_DIR . '/' . dirname( $this->copy );
		foreach ( array( 'podgagement.php', 'uninstall.php' ) as $file ) {
			wp_delete_file( "$folder/$file" );
		}
		rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		wp_cache_delete( 'plugins', 'plugins' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_loading_a_second_copy_declares_nothing_and_prints_nothing() {
		ob_start();
		require WP_PLUGIN_DIR . '/' . $this->copy;
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_activating_a_second_copy_explains_and_leaves_it_inactive() {
		$original = plugin_basename( PODGAGEMENT_FILE );
		update_option( 'active_plugins', array( $original ) );

		$level   = ob_get_level();
		$message = '';
		try {
			activate_plugin( $this->copy );
		} catch ( WPDieException $e ) {
			$message = $e->getMessage();
		}
		// Activation stopped inside WordPress's own output buffer.
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}

		$this->assertStringContainsString( 'Another copy of Podgagement, in the “podgagement” folder, is already active.', $message );
		$this->assertSame( array( $original ), get_option( 'active_plugins' ) );
	}

	public function test_both_active_shows_a_notice_on_the_plugins_screen() {
		require WP_PLUGIN_DIR . '/' . $this->copy;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		set_current_screen( 'plugins' );
		$this->assertStringContainsString( 'Another copy of Podgagement', $this->notices() );

		set_current_screen( 'dashboard' );
		$this->assertStringNotContainsString( 'Another copy of Podgagement', $this->notices() );
	}

	/**
	 * Deleting one copy leaves the settings to the other, even when the other isn't
	 * loaded, as on a network where it's active on only some sites. Here the copy on
	 * disk is the one that isn't loaded. WordPress runs uninstall.php only once per
	 * request, so this is the only test that does.
	 */
	public function test_deleting_one_copy_keeps_the_settings_for_another() {
		update_option( 'podgagement_settings', array( 'podcasts' => array( 'aaaaaaaaaaaaaaaaaaaaaaaa' ) ) );
		uninstall_plugin( plugin_basename( PODGAGEMENT_FILE ) );
		$this->assertSame( array( 'podcasts' => array( 'aaaaaaaaaaaaaaaaaaaaaaaa' ) ), get_option( 'podgagement_settings' ) );
	}

	private function notices() {
		ob_start();
		do_action( 'admin_notices' );
		return ob_get_clean();
	}
}
