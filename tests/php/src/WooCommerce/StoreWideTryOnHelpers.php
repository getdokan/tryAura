<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\WooCommerce;

use Dokan\TryAura\WooCommerce\ProductTryOn;
use Dokan\TryAura\WooCommerce\WooCommerce;
use WC_Product_Simple;

/**
 * Helpers for tests of the store-wide Try on switch.
 */
trait StoreWideTryOnHelpers {

	/**
	 * Start each test with the switch off, no run and no queued batches.
	 */
	protected function reset_store_wide_try_on(): void {
		delete_option( ProductTryOn::SETTINGS_OPTION );
		delete_option( ProductTryOn::RUN_OPTION );
		as_unschedule_all_actions( ProductTryOn::BATCH_HOOK );
		as_unschedule_all_actions( ProductTryOn::LEGACY_BULK_HOOK );
	}

	/**
	 * Save the store-wide switch the way the settings screen does: the settings route runs
	 * every value through sanitize_text_field, so `true` is stored as '1' and `false` as ''.
	 *
	 * @param bool $enabled Whether the switch is on.
	 */
	protected function save_switch_like_settings_screen( bool $enabled ): void {
		update_option(
			ProductTryOn::SETTINGS_OPTION,
			array(
				'google'      => array( 'apiKey' => 'test-key' ),
				'woocommerce' => array( 'bulkTryOnEenabled' => $enabled ? '1' : '' ),
			)
		);
	}

	/**
	 * Create a product through WooCommerce.
	 *
	 * @param string $name   Product name.
	 * @param string $status Post status.
	 *
	 * @return int Product ID.
	 */
	protected function create_product( string $name = 'Shirt', string $status = 'publish' ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( $status );

		return $product->save();
	}

	/**
	 * Create a product with Try on meta written as versions before the store-wide rules did:
	 * a value and no source.
	 *
	 * @param string $value `yes`, `no`, or '' for no meta at all.
	 *
	 * @return int Product ID.
	 */
	protected function create_legacy_product( string $value ): int {
		$product_id = $this->create_product( 'Legacy ' . $value );

		delete_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY );
		delete_post_meta( $product_id, ProductTryOn::SOURCE_META_KEY );

		if ( '' !== $value ) {
			update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, $value );
		}

		return $product_id;
	}

	/**
	 * Run queued store-wide batches until none is left, as Action Scheduler would.
	 *
	 * @param int $limit Safety stop.
	 *
	 * @return int Number of batches run.
	 */
	protected function run_queued_batches( int $limit = 100 ): int {
		$ran = 0;

		while ( $ran < $limit ) {
			$actions = as_get_scheduled_actions(
				array(
					'hook'     => ProductTryOn::BATCH_HOOK,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 1,
				)
			);

			if ( ! $actions ) {
				break;
			}

			$action_id = key( $actions );
			$action    = current( $actions );

			\ActionScheduler::store()->mark_complete( $action_id );
			do_action_ref_array( ProductTryOn::BATCH_HOOK, array_values( $action->get_args() ) );
			++$ran;
		}

		return $ran;
	}

	/**
	 * Number of `_tryaura_try_on_enabled` rows a product has.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return int
	 */
	protected function try_on_meta_rows( int $product_id ): int {
		return count( get_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, false ) );
	}
}
