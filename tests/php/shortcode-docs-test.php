<?php
/**
 * Keeps Podgagement → Shortcodes true.
 *
 * @package Podgagement
 */

use Podgagement\Shortcode_Docs;

/**
 * Shortcode documentation.
 */
class Shortcode_Docs_Test extends Podgagement_TestCase {

	public function test_documents_every_shortcode() {
		global $shortcode_tags;
		$registered = array_filter(
			array_keys( $shortcode_tags ),
			static function ( $tag ) {
				return 0 === strpos( $tag, 'podgagement' );
			}
		);
		$this->assertEqualsCanonicalizing( array_values( $registered ), array_column( Shortcode_Docs::all(), 'tag' ) );
	}

	public function test_documents_every_option_and_its_default() {
		foreach ( Shortcode_Docs::all() as $shortcode ) {
			$accepted = null;
			$read     = static function ( $out, $pairs ) use ( &$accepted ) {
				$accepted = array_map( 'strval', $pairs );
				return $out;
			};
			add_filter( "shortcode_atts_{$shortcode['tag']}", $read, 10, 2 );
			do_shortcode( "[{$shortcode['tag']}]" );
			$documented = array_column( $shortcode['options'], 'default', 'name' );
			ksort( $accepted );
			ksort( $documented );
			$this->assertSame( $accepted, $documented, $shortcode['tag'] );
			foreach ( $shortcode['options'] as $option ) {
				$this->assertNotSame( '', $option['default'] . $option['fallback'], "{$shortcode['tag']} {$option['name']}" );
			}
		}
	}

	public function test_examples_use_documented_options_and_values() {
		$options = array();
		foreach ( Shortcode_Docs::all() as $shortcode ) {
			$options[ $shortcode['tag'] ] = array_column( $shortcode['options'], 'values', 'name' );
		}
		foreach ( Shortcode_Docs::all() as $shortcode ) {
			foreach ( $shortcode['examples'] as $example ) {
				$found = preg_match_all( '/' . get_shortcode_regex( array_keys( $options ) ) . '/', $example['code'], $matches, PREG_SET_ORDER );
				$this->assertGreaterThan( 0, $found, $example['code'] );
				foreach ( $matches as $match ) {
					foreach ( (array) shortcode_parse_atts( $match[3] ) as $name => $value ) {
						if ( '' === $value ) {
							continue;
						}
						$this->assertArrayHasKey( $name, $options[ $match[2] ], $example['code'] );
						if ( $options[ $match[2] ][ $name ] ) {
							$this->assertSame( array(), array_diff( explode( ',', $value ), $options[ $match[2] ][ $name ] ), $example['code'] );
						}
					}
				}
			}
		}
	}

	public function test_documented_pages_all_work() {
		$this->answers[ '/podcasts/' . self::POD_A . '/landing-pages' ]['feedback'] = array( 'available' => true, 'url' => 'https://podcastfeedback.com/notes' );
		foreach ( array( 'love', 'follow', 'feedback' ) as $page ) {
			$this->assertStringContainsString( '<a ', do_shortcode( "[podgagement_button page=\"$page\"]" ), $page );
		}
	}
}
