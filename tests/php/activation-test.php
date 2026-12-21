<?php
/**
 * Activating the plugin, as WordPress.org's review checks it: no errors or
 * output, nothing sent anywhere, and nothing loaded outside its own screens.
 *
 * @package Podgagement
 */

class Podgagement_Activation_Test extends WP_UnitTestCase {

	/**
	 * Requests that came from this plugin's code.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		// Stay offline, and note any request the plugin makes.
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
					if ( isset( $frame['file'] ) && 0 === strpos( $frame['file'], PODGAGEMENT_DIR ) && false === strpos( $frame['file'], '/tests/' ) ) {
						$this->requests[] = $url;
						break;
					}
				}
				return new WP_Error( 'offline', 'Tests stay offline.' );
			},
			10,
			3
		);
	}

	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Activate in a fresh WordPress, so loading the plugin is checked too.
	 */
	public function test_activates_without_output_requests_or_saved_changes() {
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fresh-activation.php' ) . ' 2>&1';
		exec( $command, $lines, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		$report = json_decode( (string) end( $lines ), true );
		$this->assertIsArray( $report, implode( "\n", $lines ) );
		$this->assertSame( 0, $status );

		$this->assertFalse( $report['loaded_before'], 'The plugin was already loaded, so this checked nothing.' );
		$this->assertTrue( $report['loaded_after'] );
		// WordPress reports any output while loading or activating as an error.
		$this->assertSame( '', $report['error'] );
		$this->assertTrue( $report['active'] );
		$this->assertSame( array(), $report['requests'] );
		// Any option, autoloaded or not, including scheduled events.
		$this->assertSame( array(), $report['changed'] );
	}

	public function test_deactivating_stops_background_refreshes() {
		wp_schedule_single_event( time() + 60, Podgagement\Repository::REFRESH_HOOK, array( 'podcasts', array() ) );
		do_action( 'deactivate_' . plugin_basename( PODGAGEMENT_FILE ) );
		$this->assertFalse( wp_next_scheduled( Podgagement\Repository::REFRESH_HOOK, array( 'podcasts', array() ) ) );
	}

	public function test_plugins_screen_and_dashboard_stay_untouched() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		foreach ( array( 'plugins' => 'plugins.php', 'dashboard' => 'index.php' ) as $screen => $hook ) {
			set_current_screen( $screen );
			Podgagement\Admin::init();
			do_action( 'admin_enqueue_scripts', $hook );
			do_action( 'wp_dashboard_setup' );
			ob_start();
			do_action( 'admin_notices' );
			$notices = ob_get_clean();

			$this->assertStringNotContainsStringIgnoringCase( 'podgagement', $notices, $screen );
			$this->assertSame( array(), preg_grep( '/^podgagement/', wp_styles()->queue ), $screen );
			$this->assertSame( array(), preg_grep( '/^podgagement/', wp_scripts()->queue ), $screen );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_own_screens_load_their_assets() {
		$_GET['page'] = 'podgagement-settings';
		set_current_screen( 'toplevel_page_podgagement' );
		Podgagement\Admin::init();
		do_action( 'admin_enqueue_scripts', 'podgagement_page_podgagement-settings' );
		unset( $_GET['page'] );

		$this->assertTrue( wp_style_is( 'podgagement-admin' ) );
		// Without its script, the screen would never get past "Loading…".
		$this->assertTrue( wp_script_is( Podgagement\Admin::SCRIPT ) );
		$this->assertSame( array(), $this->requests );
	}
}
