<?php
/**
 * Activating the plugin, as WordPress.org's review checks it: no errors or
 * output, nothing sent anywhere, and nothing loaded outside its own screens.
 *
 * @package Podgagement
 */

class Podgagement_Activation_Test extends WP_UnitTestCase {

	const PLUGIN = 'podgagement/podgagement.php';

	/**
	 * Requests that came from this plugin's code.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		delete_option( 'active_plugins' );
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

	public function test_activates_without_output_or_changes() {
		$options = wp_load_alloptions();
		$cron    = _get_cron_array();

		$result = activate_plugin( self::PLUGIN );

		// WordPress returns an error for any output, such as a PHP notice.
		$this->assertNull( $result );
		$this->assertTrue( is_plugin_active( self::PLUGIN ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $cron, _get_cron_array() );
		wp_cache_delete( 'alloptions', 'options' );
		$added = array_diff( array_keys( wp_load_alloptions() ), array_keys( $options ) );
		$this->assertSame( array(), preg_grep( '/podgagement/i', $added ) );
	}

	public function test_plugins_screen_and_dashboard_stay_untouched() {
		activate_plugin( self::PLUGIN );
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
		$this->assertSame( array(), $this->requests );
	}
}
