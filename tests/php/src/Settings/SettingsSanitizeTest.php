<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\Settings;

use Dokan\TryAura\Admin\Admin;
use Dokan\TryAura\Settings\Settings;
use Dokan\TryAura\Test\TryAuraTestCase;

/**
 * Shared settings sanitizing and merging (both write paths: REST and admin).
 *
 * @covers \Dokan\TryAura\Settings\Settings
 * @covers \Dokan\TryAura\Admin\Admin::sanitize_settings
 */
class SettingsSanitizeTest extends TryAuraTestCase {

	public function test_sanitize_types_known_keys_and_keeps_unknown_ones(): void {
		$clean = Settings::sanitize(
			array(
				'google'      => array(
					'apiKey'     => '  key<b>x</b>  ',
					'imageModel' => array( 'not', 'a', 'string' ),
				),
				'woocommerce' => array(
					'bulkTryOnEenabled' => '1',
					'newOption'         => '<i>value</i>',
				),
				'newSection'  => array( 'flag' => true ),
			)
		);

		$this->assertSame( 'keyx', $clean['google']['apiKey'] );
		$this->assertSame( '', $clean['google']['imageModel'] );
		$this->assertTrue( $clean['woocommerce']['bulkTryOnEenabled'] );
		$this->assertSame( 'value', $clean['woocommerce']['newOption'] );
		$this->assertSame( '1', $clean['newSection']['flag'] );
	}

	public function test_sanitize_drops_a_scalar_for_a_known_section(): void {
		$this->assertSame( array(), Settings::sanitize( array( 'google' => 'oops' ) ) );
		$this->assertSame( array(), Settings::sanitize( 'not an array' ) );
	}

	public function test_merge_changes_only_what_is_sent(): void {
		$merged = Settings::merge(
			array(
				'google'      => array(
					'apiKey'     => 'key',
					'imageModel' => 'old',
				),
				'woocommerce' => array( 'bulkTryOnEenabled' => true ),
			),
			array( 'google' => array( 'imageModel' => 'new' ) )
		);

		$this->assertSame(
			array(
				'google'      => array(
					'apiKey'     => 'key',
					'imageModel' => 'new',
				),
				'woocommerce' => array( 'bulkTryOnEenabled' => true ),
			),
			$merged
		);
	}

	public function test_admin_sanitize_matches_the_rest_route(): void {
		$value = array(
			'google'      => array( 'apiKey' => 'key' ),
			'woocommerce' => array( 'bulkTryOnEenabled' => 'false' ),
			'newSection'  => array( 'flag' => 'kept' ),
		);

		$admin = new Admin();

		$this->assertSame( Settings::sanitize( $value ), $admin->sanitize_settings( $value ) );
		$this->assertFalse( $admin->sanitize_settings( $value )['woocommerce']['bulkTryOnEenabled'] );
		$this->assertSame( 'kept', $admin->sanitize_settings( $value )['newSection']['flag'] );
	}
}
