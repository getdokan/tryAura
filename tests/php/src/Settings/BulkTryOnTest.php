<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\Settings;

use Dokan\TryAura\Test\TryAuraTestCase;
use Dokan\TryAura\Test\WooCommerce\StoreWideTryOnHelpers;
use Dokan\TryAura\WooCommerce\ProductTryOn;

/**
 * The store-wide Try on switch route (SettingsController::bulk_try_on) — WooCommerce-gated.
 *
 * @covers \Dokan\TryAura\Rest\SettingsController
 */
class BulkTryOnTest extends TryAuraTestCase {

	use StoreWideTryOnHelpers;

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->reset_store_wide_try_on();
	}

	public function tear_down(): void {
		$this->reset_store_wide_try_on();

		parent::tear_down();
	}

	public function test_saves_the_switch_when_the_catalog_is_empty(): void {
		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => true ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['done'] );
		$this->assertSame( 0, $data['count'] );
		$this->assertStringContainsString( 'New products get it too', $data['message'] );
		$this->assertTrue( ProductTryOn::is_store_wide_enabled(), 'New products added later must see the switch on.' );
	}

	public function test_enabling_covers_products_of_every_status(): void {
		$published = $this->create_product( 'Cap' );
		$draft     = $this->create_product( 'Shirt', 'draft' );
		$private   = $this->create_product( 'Scarf', 'private' );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => true ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['done'] );
		$this->assertSame( 3, $response->get_data()['count'] );

		foreach ( array( $published, $draft, $private ) as $product_id ) {
			$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
		}
	}

	public function test_enable_and_disable_have_their_own_messages(): void {
		$this->create_product( 'Cap' );

		$enabled  = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => true ) )->get_data()['message'];
		$disabled = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => false ) )->get_data()['message'];

		$this->assertStringContainsString( 'now on', $enabled );
		$this->assertStringContainsString( 'now off', $disabled );
		$this->assertNotSame( $enabled, $disabled );
	}

	public function test_saving_the_switch_keeps_the_other_settings(): void {
		$this->save_switch_like_settings_screen( true );

		$this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => false ) );

		$settings = get_option( ProductTryOn::SETTINGS_OPTION );
		$this->assertSame( 'test-key', $settings['google']['apiKey'] );
		$this->assertFalse( ProductTryOn::is_store_wide_enabled() );
	}

	public function test_large_catalog_finishes_in_background_batches(): void {
		add_filter(
			'tryaura_store_wide_try_on_batch_size',
			static function () {
				return 2;
			}
		);

		$ids = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$ids[] = $this->create_product( "Product {$i}" );
		}

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => true ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $data['done'] );
		$this->assertSame( 5, $data['count'] );
		$this->assertStringContainsString( '5 products in the background', $data['message'] );

		$this->assertSame( 2, $this->run_queued_batches() );

		foreach ( $ids as $product_id ) {
			$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
		}
		$this->assertGreaterThan( 0, ProductTryOn::get_run()['done'] );
	}

	public function test_requires_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => true ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( ProductTryOn::is_store_wide_enabled() );
	}
}
