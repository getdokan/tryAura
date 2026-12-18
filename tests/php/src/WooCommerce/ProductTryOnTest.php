<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\WooCommerce;

use Dokan\TryAura\Test\TryAuraTestCase;
use Dokan\TryAura\WooCommerce\ProductTryOn;
use Dokan\TryAura\WooCommerce\WooCommerce;

/**
 * The store-wide "Enable for All Products" switch and per-product Try on state (#81).
 *
 * @covers \Dokan\TryAura\WooCommerce\ProductTryOn
 * @covers \Dokan\TryAura\WooCommerce\WooCommerce::bulk_update_products_try_on
 */
class ProductTryOnTest extends TryAuraTestCase {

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

	/**
	 * Save the switch through the REST route the settings screen calls.
	 *
	 * @param bool $enabled Whether the switch is on.
	 */
	private function save_switch( bool $enabled ): void {
		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/bulk-try-on', array( 'enabled' => $enabled ) );

		$this->assertSame( 200, $response->get_status() );
	}

	// -----------------------------------------------------------------
	// New products.
	// -----------------------------------------------------------------

	public function test_new_product_gets_try_on_while_the_switch_is_on(): void {
		$this->save_switch_like_settings_screen( true );

		$product_id = $this->create_product();

		$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
		$this->assertSame( ProductTryOn::SOURCE_STORE, ProductTryOn::get_source( $product_id ) );
		$this->assertSame( 1, $this->try_on_meta_rows( $product_id ), 'Exactly one meta row after WC_Product::save().' );
	}

	public function test_new_product_gets_try_on_after_the_switch_was_saved_on(): void {
		$this->save_switch( true );

		$product_id = $this->create_product( 'Added next week' );

		$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
	}

	public function test_new_product_stays_off_while_the_switch_is_off(): void {
		$this->save_switch_like_settings_screen( false );

		$product_id = $this->create_product();

		$this->assertFalse( ProductTryOn::is_enabled( $product_id ) );
		$this->assertFalse( metadata_exists( 'post', $product_id, WooCommerce::TRY_ON_META_KEY ) );
	}

	public function test_product_created_in_the_classic_editor_gets_try_on_on_its_first_save(): void {
		$this->save_switch_like_settings_screen( true );

		// "Add New" makes an auto-draft first; it gets nothing yet.
		$product_id = wp_insert_post(
			array(
				'post_type'   => 'product',
				'post_status' => 'auto-draft',
				'post_title'  => 'Auto Draft',
			)
		);
		$this->assertFalse( metadata_exists( 'post', $product_id, WooCommerce::TRY_ON_META_KEY ) );

		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_status' => 'publish',
				'post_title'  => 'Linen Shirt',
			)
		);

		$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
		$this->assertSame( 1, $this->try_on_meta_rows( $product_id ) );
	}

	public function test_saving_a_product_switched_off_by_hand_does_not_switch_it_back_on(): void {
		$this->save_switch_like_settings_screen( true );
		$product_id = $this->create_product();

		ProductTryOn::set_by_hand( $product_id, false );
		wp_update_post(
			array(
				'ID'         => $product_id,
				'post_title' => 'Renamed',
			)
		);

		$this->assertFalse( ProductTryOn::is_enabled( $product_id ) );
	}

	public function test_duplicate_keeps_the_original_choice_with_a_single_meta_row(): void {
		if ( ! class_exists( '\WC_Admin_Duplicate_Product' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
		}

		$this->save_switch_like_settings_screen( true );
		$original_id = $this->create_product( 'Original' );
		ProductTryOn::set_by_hand( $original_id, false );

		$duplicate    = ( new \WC_Admin_Duplicate_Product() )->product_duplicate( wc_get_product( $original_id ) );
		$duplicate_id = $duplicate->get_id();

		$this->assertNotSame( $original_id, $duplicate_id );
		$this->assertFalse( ProductTryOn::is_enabled( $duplicate_id ) );
		$this->assertSame( ProductTryOn::SOURCE_MANUAL, ProductTryOn::get_source( $duplicate_id ) );
		$this->assertSame( 1, $this->try_on_meta_rows( $duplicate_id ) );
	}

	// -----------------------------------------------------------------
	// Store-wide changes.
	// -----------------------------------------------------------------

	public function test_product_switched_off_by_hand_stays_off_when_the_switch_is_saved_again(): void {
		$hand_off = $this->create_product( 'Switched off by hand' );
		$other    = $this->create_product( 'Other' );

		$this->save_switch( true );
		$this->assertTrue( ProductTryOn::is_enabled( $hand_off ) );

		// The merchant switches one product off in the Products list.
		ProductTryOn::set_by_hand( $hand_off, false );

		$this->save_switch( true );

		$this->assertFalse( ProductTryOn::is_enabled( $hand_off ) );
		$this->assertTrue( ProductTryOn::is_enabled( $other ) );
	}

	public function test_switching_off_only_reverts_products_that_had_try_on_from_the_switch(): void {
		$from_switch = $this->create_product( 'From switch' );
		$draft       = $this->create_product( 'Draft from switch', 'draft' );
		$hand_on     = $this->create_product( 'Switched on by hand' );
		ProductTryOn::set_by_hand( $hand_on, true );

		$this->save_switch( true );
		$this->assertTrue( ProductTryOn::is_enabled( $from_switch ) );
		$this->assertTrue( ProductTryOn::is_enabled( $draft ), 'Drafts are covered too.' );

		$this->save_switch( false );

		$this->assertFalse( ProductTryOn::is_enabled( $from_switch ) );
		$this->assertFalse( ProductTryOn::is_enabled( $draft ), 'A draft must not go live with Try on from a switch that is off.' );
		$this->assertTrue( ProductTryOn::is_enabled( $hand_on ) );
		$this->assertSame( ProductTryOn::SOURCE_MANUAL, ProductTryOn::get_source( $hand_on ) );
	}

	public function test_switching_off_leaves_products_that_never_had_try_on_untouched(): void {
		$product_id = $this->create_product();

		$this->save_switch( false );

		$this->assertFalse( metadata_exists( 'post', $product_id, WooCommerce::TRY_ON_META_KEY ) );
	}

	public function test_switching_off_turns_off_products_switched_on_by_the_old_one_off_run(): void {
		$legacy = $this->create_legacy_product( 'yes' );

		$this->save_switch( false );

		$this->assertFalse( ProductTryOn::is_enabled( $legacy ) );
		$this->assertSame( ProductTryOn::SOURCE_STORE, ProductTryOn::get_source( $legacy ) );
	}

	public function test_large_store_runs_in_batches_and_a_newer_save_replaces_the_run(): void {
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

		$first = ProductTryOn::start_run( true );

		$this->assertSame( 0, $first['done'], 'Five products do not fit in one batch of two.' );
		$this->assertTrue( ProductTryOn::is_enabled( $ids[0] ) );
		$this->assertTrue( ProductTryOn::is_enabled( $ids[1] ) );
		$this->assertFalse( ProductTryOn::is_enabled( $ids[2] ), 'The rest waits for the next batch.' );

		// The merchant saves the switch off before the first run finished.
		$second = ProductTryOn::start_run( false );

		// A batch of the replaced run does nothing.
		ProductTryOn::run_batch( $first['id'], $ids[1] );
		$this->assertFalse( ProductTryOn::is_enabled( $ids[2] ) );

		$this->assertGreaterThan( 0, $this->run_queued_batches() );

		foreach ( $ids as $product_id ) {
			$this->assertFalse( ProductTryOn::is_enabled( $product_id ) );
		}

		$run = ProductTryOn::get_run();
		$this->assertSame( $second['id'], $run['id'] );
		$this->assertGreaterThan( 0, $run['done'] );
	}

	public function test_a_batch_sees_a_run_started_by_another_request(): void {
		global $wpdb;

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

		$first = ProductTryOn::start_run( true );

		// Another request replaces the run. This process (an Action Scheduler runner) still has the old one cached.
		$replacement = array_merge(
			$first,
			array(
				'id'      => 'started-by-another-request',
				'enabled' => false,
			)
		);
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $replacement ) ), array( 'option_name' => ProductTryOn::RUN_OPTION ) );
		$this->assertSame( $first['id'], get_option( ProductTryOn::RUN_OPTION )['id'], 'Precondition: the old run is still cached in this process.' );

		ProductTryOn::run_batch( $first['id'], $ids[1] );

		$this->assertFalse( ProductTryOn::is_enabled( $ids[2] ), 'A replaced run must not carry on.' );
		$this->assertSame( 'started-by-another-request', ProductTryOn::get_run( true )['id'], 'The newer run is never overwritten.' );
		$this->assertSame( 0, ProductTryOn::get_run()['done'] );
	}

	public function test_jobs_queued_by_the_old_bulk_hook_respect_products_switched_by_hand(): void {
		$hand_off = $this->create_product( 'Switched off by hand' );
		$untouched = $this->create_product( 'Untouched' );
		ProductTryOn::set_by_hand( $hand_off, false );

		do_action( ProductTryOn::LEGACY_BULK_HOOK, array( $hand_off, $untouched ), 'yes' );

		$this->assertFalse( ProductTryOn::is_enabled( $hand_off ) );
		$this->assertTrue( ProductTryOn::is_enabled( $untouched ) );
	}

	public function test_saving_the_switch_cancels_jobs_queued_by_the_old_bulk_hook(): void {
		$product_id = $this->create_product();
		WC()->queue()->add(
			ProductTryOn::LEGACY_BULK_HOOK,
			array(
				'product_ids' => array( $product_id ),
				'enabled'     => 'yes',
			),
			'tryaura'
		);

		$this->save_switch( false );

		$this->assertFalse( as_has_scheduled_action( ProductTryOn::LEGACY_BULK_HOOK ) );
	}

	// -----------------------------------------------------------------
	// Upgrade from the one-off switch.
	// -----------------------------------------------------------------

	public function test_upgrade_with_the_switch_on_covers_products_added_later_and_keeps_hand_switched_off_ones_off(): void {
		$this->save_switch_like_settings_screen( true );

		$bulk_on     = $this->create_legacy_product( 'yes' );
		$hand_off    = $this->create_legacy_product( 'no' );
		$added_later = $this->create_legacy_product( '' );

		delete_option( ProductTryOn::VERSION_OPTION );
		ProductTryOn::maybe_migrate();

		$this->assertSame( 0, ProductTryOn::get_run()['done'], 'The upgrade run happens in the background.' );
		$this->run_queued_batches();

		$this->assertTrue( ProductTryOn::is_enabled( $bulk_on ) );
		$this->assertSame( ProductTryOn::SOURCE_STORE, ProductTryOn::get_source( $bulk_on ) );
		$this->assertTrue( ProductTryOn::is_enabled( $added_later ), 'Products added after the old one-off run get Try on.' );
		$this->assertFalse( ProductTryOn::is_enabled( $hand_off ) );
		$this->assertSame( ProductTryOn::SOURCE_MANUAL, ProductTryOn::get_source( $hand_off ) );

		// Saving the switch again keeps the product switched off by hand off.
		$this->save_switch( true );
		$this->assertFalse( ProductTryOn::is_enabled( $hand_off ) );

		// Runs once.
		$run_id = ProductTryOn::get_run()['id'];
		ProductTryOn::maybe_migrate();
		$this->assertSame( $run_id, ProductTryOn::get_run()['id'] );
	}

	public function test_upgrade_with_the_switch_off_changes_nothing(): void {
		$this->save_switch_like_settings_screen( false );
		$legacy = $this->create_legacy_product( 'yes' );

		delete_option( ProductTryOn::VERSION_OPTION );
		ProductTryOn::maybe_migrate();

		$this->assertSame( array(), ProductTryOn::get_run() );
		$this->assertFalse( as_has_scheduled_action( ProductTryOn::BATCH_HOOK ) );
		$this->assertTrue( ProductTryOn::is_enabled( $legacy ) );
		$this->assertNotEmpty( get_option( ProductTryOn::VERSION_OPTION ) );
	}

	// -----------------------------------------------------------------
	// State.
	// -----------------------------------------------------------------

	public function test_only_yes_means_try_on_is_on(): void {
		$product_id = $this->create_product();

		update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, '1' );
		$this->assertFalse( ProductTryOn::is_enabled( $product_id ) );

		update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, 'yes' );
		$this->assertTrue( ProductTryOn::is_enabled( $product_id ) );
	}

	public function test_switch_value_saved_by_the_settings_screen_is_read_as_a_boolean(): void {
		$this->save_switch_like_settings_screen( true );
		$this->assertTrue( ProductTryOn::is_store_wide_enabled() );

		$this->save_switch_like_settings_screen( false );
		$this->assertFalse( ProductTryOn::is_store_wide_enabled() );

		delete_option( ProductTryOn::SETTINGS_OPTION );
		$this->assertFalse( ProductTryOn::is_store_wide_enabled() );
	}
}
