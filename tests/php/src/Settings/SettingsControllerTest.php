<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\Settings;

use Dokan\TryAura\Test\TryAuraTestCase;

/**
 * @covers \Dokan\TryAura\Rest\SettingsController
 */
class SettingsControllerTest extends TryAuraTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up(): void {
		parent::set_up();

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		delete_option( 'tryaura_settings' );
	}

	public function test_get_returns_saved_settings(): void {
		update_option( 'tryaura_settings', array( 'google' => array( 'apiKey' => 'saved-key' ) ) );

		$response = $this->dispatch( 'GET', '/tryaura/v1/settings' );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'saved-key', $data['tryaura_settings']['google']['apiKey'] );
	}

	public function test_post_saves_settings(): void {
		$response = $this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google'      => array(
						'imageModel' => 'gemini-2.5-flash-image',
					),
					'woocommerce' => array(
						'bulkTryOnEenabled' => true,
					),
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'gemini-2.5-flash-image', $saved['google']['imageModel'] );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
	}

	public function test_post_sanitizes_input(): void {
		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google' => array( 'imageModel' => "  model<script>  " ),
				),
			)
		);

		$saved = get_option( 'tryaura_settings' );
		$this->assertStringNotContainsString( '<script>', $saved['google']['imageModel'] );
	}

	/**
	 * The key is only written by settings/gemini/connect (which tests it) and
	 * settings/gemini/disconnect.
	 */
	public function test_post_does_not_change_the_api_key(): void {
		update_option( 'tryaura_settings', array( 'google' => array( 'apiKey' => 'connected-key' ) ) );

		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google' => array( 'apiKey' => 'unchecked-key' ),
				),
			)
		);

		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'connected-key', $saved['google']['apiKey'] );
	}

	/**
	 * Regression for #2: saving one section must not reset another.
	 */
	public function test_post_of_one_section_keeps_the_others(): void {
		update_option(
			'tryaura_settings',
			array(
				'google'      => array(
					'apiKey'     => 'saved-key',
					'imageModel' => 'old-model',
				),
				'woocommerce' => array( 'bulkTryOnEenabled' => true ),
				'other'       => array( 'flag' => 'kept' ),
			)
		);

		$response = $this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google' => array( 'imageModel' => 'new-model' ),
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'new-model', $saved['google']['imageModel'] );
		$this->assertSame( 'saved-key', $saved['google']['apiKey'] );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
		$this->assertSame( 'kept', $saved['other']['flag'] );

		// The response carries the full merged settings.
		$data = $response->get_data();
		$this->assertTrue( $data['tryaura_settings']['woocommerce']['bulkTryOnEenabled'] );
	}

	/**
	 * Regression for #2: a stale copy of the Gemini section posted by another
	 * screen can't roll the key back.
	 */
	public function test_post_with_stale_google_section_keeps_the_saved_key(): void {
		update_option(
			'tryaura_settings',
			array(
				'google'      => array( 'apiKey' => 'new-key' ),
				'woocommerce' => array( 'bulkTryOnEenabled' => false ),
			)
		);

		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google'      => array( 'apiKey' => 'old-key' ),
					'woocommerce' => array( 'bulkTryOnEenabled' => true ),
				),
			)
		);

		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'new-key', $saved['google']['apiKey'] );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
	}

	public function test_post_stores_bulk_try_on_as_boolean(): void {
		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array( 'tryaura_settings' => array( 'woocommerce' => array( 'bulkTryOnEenabled' => true ) ) )
		);
		$this->assertTrue( get_option( 'tryaura_settings' )['woocommerce']['bulkTryOnEenabled'] );

		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array( 'tryaura_settings' => array( 'woocommerce' => array( 'bulkTryOnEenabled' => false ) ) )
		);
		$this->assertFalse( get_option( 'tryaura_settings' )['woocommerce']['bulkTryOnEenabled'] );
	}

	public function test_post_ignores_a_scalar_for_a_known_section(): void {
		update_option( 'tryaura_settings', array( 'woocommerce' => array( 'bulkTryOnEenabled' => true ) ) );

		$this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array( 'tryaura_settings' => array( 'woocommerce' => 'oops' ) )
		);

		$this->assertTrue( get_option( 'tryaura_settings' )['woocommerce']['bulkTryOnEenabled'] );
	}

	public function test_read_only_ignores_the_google_section_only(): void {
		add_filter( 'tryaura_is_gemini_settings_readonly', '__return_true' );
		update_option(
			'tryaura_settings',
			array(
				'google'      => array( 'imageModel' => 'locked-model' ),
				'woocommerce' => array( 'bulkTryOnEenabled' => false ),
			)
		);

		$response = $this->dispatch(
			'POST',
			'/tryaura/v1/settings',
			array(
				'tryaura_settings' => array(
					'google'      => array( 'imageModel' => 'other-model' ),
					'woocommerce' => array( 'bulkTryOnEenabled' => true ),
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'locked-model', $saved['google']['imageModel'] );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
	}

	public function test_get_includes_the_gemini_connection_status(): void {
		$response = $this->dispatch( 'GET', '/tryaura/v1/settings' );

		$data = $response->get_data();
		$this->assertSame( 'not_connected', $data['gemini_connection']['status'] );
		$this->assertFalse( $data['gemini_connection']['needsCheck'] );
	}

	public function test_requires_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$response = $this->dispatch( 'GET', '/tryaura/v1/settings' );

		$this->assertSame( 403, $response->get_status() );
	}
}
