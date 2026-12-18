<?php
/**
 * Per-product Try on state and the store-wide switch.
 *
 * @since PLUGIN_SINCE
 *
 * @package TryAura
 */

namespace Dokan\TryAura\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Per-product Try on state and the store-wide "Enable for All Products" switch.
 *
 * The product meta `_tryaura_try_on_enabled` always holds the effective state, `yes` or `no`,
 * so every reader agrees on whether a product has Try on. A second meta records who set it:
 * the merchant by hand in the Products list, or the store-wide switch. A store-wide change
 * only touches products the switch is responsible for, so a product switched off by hand
 * stays off, and a product switched on by hand keeps Try on when the switch is turned off.
 *
 * @since PLUGIN_SINCE
 */
class ProductTryOn {

	/**
	 * Meta key recording who set the product's Try on state.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const SOURCE_META_KEY = '_tryaura_try_on_source';

	/**
	 * Source: the merchant switched Try on by hand for this product.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const SOURCE_MANUAL = 'manual';

	/**
	 * Source: the store-wide switch set Try on for this product.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const SOURCE_STORE = 'store';

	/**
	 * Action Scheduler hook that runs one batch of a store-wide change.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const BATCH_HOOK = 'tryaura_store_wide_try_on_batch';

	/**
	 * Action Scheduler hook used before PLUGIN_SINCE. Jobs queued before an upgrade still run.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const LEGACY_BULK_HOOK = 'tryaura_bulk_update_products_try_on';

	/**
	 * Option holding the current store-wide run.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const RUN_OPTION = 'tryaura_store_wide_try_on_run';

	/**
	 * Option marking that existing products were brought under the store-wide switch rules.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const VERSION_OPTION = 'tryaura_store_wide_try_on_version';

	/**
	 * Plugin settings option that holds the store-wide switch.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const SETTINGS_OPTION = 'tryaura_settings';

	/**
	 * Products handled by one batch, unless filtered.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const DEFAULT_BATCH_SIZE = 100;

	/**
	 * Class constructor.
	 *
	 * @since PLUGIN_SINCE
	 */
	public function __construct() {
		// Products created through WooCommerce (admin, REST API, import, duplicate). Runs after the product's own meta is saved.
		add_action( 'woocommerce_new_product', array( $this, 'apply_default_to_new_product' ), 20 );

		// The classic editor creates an auto-draft first; its first real save is an update.
		add_action( 'save_post_product', array( $this, 'apply_default_on_save' ), 20, 3 );

		add_action( self::BATCH_HOOK, array( __CLASS__, 'run_batch' ), 10, 2 );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_migrate' ) );
	}

	/**
	 * Whether Try on is switched on for a product.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return bool
	 */
	public static function is_enabled( int $product_id ): bool {
		return 'yes' === get_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, true );
	}

	/**
	 * Who set the product's Try on state: `manual`, `store`, or empty when nobody has yet.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return string
	 */
	public static function get_source( int $product_id ): string {
		return (string) get_post_meta( $product_id, self::SOURCE_META_KEY, true );
	}

	/**
	 * Whether the store-wide "Enable for All Products" switch is on.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return bool
	 */
	public static function is_store_wide_enabled(): bool {
		$settings = get_option( self::SETTINGS_OPTION, array() );
		$value    = is_array( $settings ) && isset( $settings['woocommerce']['bulkTryOnEenabled'] ) ? $settings['woocommerce']['bulkTryOnEenabled'] : false;

		return rest_sanitize_boolean( $value );
	}

	/**
	 * Save the store-wide switch, keeping the rest of the settings as they are.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param bool $enabled Whether the switch is on.
	 *
	 * @return void
	 */
	public static function set_store_wide_enabled( bool $enabled ): void {
		$settings = get_option( self::SETTINGS_OPTION, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( ! isset( $settings['woocommerce'] ) || ! is_array( $settings['woocommerce'] ) ) {
			$settings['woocommerce'] = array();
		}

		$settings['woocommerce']['bulkTryOnEenabled'] = $enabled;

		update_option( self::SETTINGS_OPTION, $settings );
	}

	/**
	 * Switch Try on for one product by hand. Store-wide changes leave it alone afterwards.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $enabled    Whether Try on is on.
	 *
	 * @return void
	 */
	public static function set_by_hand( int $product_id, bool $enabled ): void {
		update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, $enabled ? 'yes' : 'no' );
		update_post_meta( $product_id, self::SOURCE_META_KEY, self::SOURCE_MANUAL );
	}

	/**
	 * Apply the store-wide switch to one product.
	 *
	 * Products switched by hand are left alone. Switching off only turns off products that
	 * have Try on from the switch; a product that never had Try on is not touched.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $enabled    Whether the store-wide switch is on.
	 * @param bool $legacy     Whether this run brings data from before PLUGIN_SINCE under the rules,
	 *                         with the switch already on.
	 *
	 * @return bool Whether the product's Try on state changed.
	 */
	public static function apply_store_wide( int $product_id, bool $enabled, bool $legacy = false ): bool {
		$source = self::get_source( $product_id );

		if ( self::SOURCE_MANUAL === $source ) {
			return false;
		}

		$value = (string) get_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, true );

		if ( $legacy && '' === $source && 'no' === $value ) {
			// The old one-off run switched every product on, so "off" means the merchant switched it off by hand.
			update_post_meta( $product_id, self::SOURCE_META_KEY, self::SOURCE_MANUAL );

			return false;
		}

		if ( ! $enabled && '' === $value ) {
			return false;
		}

		$target  = $enabled ? 'yes' : 'no';
		$changed = $target !== $value;

		if ( $changed ) {
			update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, $target );
		}

		if ( self::SOURCE_STORE !== $source ) {
			update_post_meta( $product_id, self::SOURCE_META_KEY, self::SOURCE_STORE );
		}

		return $changed;
	}

	/**
	 * Give a product created through WooCommerce Try on when the store-wide switch is on.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	public function apply_default_to_new_product( $product_id ): void {
		self::maybe_apply_default( (int) $product_id );
	}

	/**
	 * Give a product saved without any Try on state Try on when the store-wide switch is on.
	 *
	 * Only updates: WooCommerce saves a new product's own meta after `save_post`, so new
	 * products are handled on `woocommerce_new_product` instead.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether an existing post was updated.
	 *
	 * @return void
	 */
	public function apply_default_on_save( $post_id, $post, $update ): void {
		if ( ! $update ) {
			return;
		}

		self::maybe_apply_default( (int) $post_id );
	}

	/**
	 * Switch Try on on for a product nobody has decided on yet, when the store-wide switch is on.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	private static function maybe_apply_default( int $product_id ): void {
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			return;
		}

		if ( in_array( get_post_status( $product_id ), array( 'auto-draft', 'trash' ), true ) ) {
			return;
		}

		// A duplicate keeps the original's state; a product switched by hand keeps its choice.
		if ( metadata_exists( 'post', $product_id, WooCommerce::TRY_ON_META_KEY ) ) {
			return;
		}

		if ( ! self::is_store_wide_enabled() ) {
			return;
		}

		update_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, 'yes' );
		update_post_meta( $product_id, self::SOURCE_META_KEY, self::SOURCE_STORE );
	}

	/**
	 * Start applying the store-wide switch to every product.
	 *
	 * Replaces any run still in progress. The work is split into batches run by Action
	 * Scheduler, so stores of any size finish without a timeout.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param bool $enabled             Whether the store-wide switch is on.
	 * @param bool $legacy              Whether to bring data from before PLUGIN_SINCE under the rules.
	 * @param bool $run_first_batch_now Run the first batch in this request, so small stores finish at once.
	 *
	 * @return array The run: id, enabled, legacy, started, done (timestamp, 0 while running).
	 */
	public static function start_run( bool $enabled, bool $legacy = false, bool $run_first_batch_now = true ): array {
		$previous = self::get_run( true );

		// The upgrade run had not reached every product: keep reading old data the same way.
		if ( ! empty( $previous['legacy'] ) && empty( $previous['done'] ) ) {
			$legacy = true;
		}

		$run = array(
			'id'      => wp_generate_uuid4(),
			'enabled' => $enabled,
			'legacy'  => $legacy,
			'started' => time(),
			'done'    => 0,
		);

		update_option( self::RUN_OPTION, $run, false );

		self::cancel_pending_batches();

		if ( $run_first_batch_now ) {
			self::run_batch( $run['id'], 0 );
		} else {
			self::queue_batch( $run['id'], 0 );
		}

		return self::get_run();
	}

	/**
	 * Run one batch of a store-wide change, then queue the next one.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $run_id   Run the batch belongs to. A batch of a replaced run does nothing.
	 * @param int    $after_id Handle products with a higher ID than this.
	 *
	 * @return void
	 */
	public static function run_batch( $run_id, $after_id = 0 ): void {
		$run_id = (string) $run_id;

		// Action Scheduler runs batches back to back in one process: read the run fresh, as a newer save may have replaced it.
		$run = self::get_run( true );

		if ( ! self::is_current_run( $run, $run_id ) ) {
			return;
		}

		$batch_size  = self::batch_size();
		$product_ids = self::next_product_ids( (int) $after_id, $batch_size );

		if ( $product_ids ) {
			update_meta_cache( 'post', $product_ids );

			foreach ( $product_ids as $product_id ) {
				self::apply_store_wide( $product_id, ! empty( $run['enabled'] ), ! empty( $run['legacy'] ) );
			}
		}

		// Replaced while this batch ran: the newer run covers every product, so stop here.
		$run = self::get_run( true );

		if ( ! self::is_current_run( $run, $run_id ) ) {
			return;
		}

		if ( count( $product_ids ) === $batch_size ) {
			self::queue_batch( $run_id, (int) end( $product_ids ) );

			return;
		}

		$run['done'] = time();
		update_option( self::RUN_OPTION, $run, false );
	}

	/**
	 * The current or last store-wide run.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param bool $fresh Skip this request's option cache, to see a run started by another request.
	 *
	 * @return array Empty when no run was ever started.
	 */
	public static function get_run( bool $fresh = false ): array {
		if ( $fresh ) {
			wp_cache_delete( self::RUN_OPTION, 'options' );

			$notoptions = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $notoptions ) && isset( $notoptions[ self::RUN_OPTION ] ) ) {
				unset( $notoptions[ self::RUN_OPTION ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
		}

		$run = get_option( self::RUN_OPTION, array() );

		return is_array( $run ) ? $run : array();
	}

	/**
	 * Whether a run is the current one and still has products to do.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param array  $run    Run as stored.
	 * @param string $run_id Run ID a batch belongs to.
	 *
	 * @return bool
	 */
	private static function is_current_run( array $run, string $run_id ): bool {
		return ! empty( $run['id'] ) && $run_id === $run['id'] && empty( $run['done'] );
	}

	/**
	 * Number of products a store-wide change covers, not counting trashed ones.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return int
	 */
	public static function count_products(): int {
		$counts = (array) wp_count_posts( 'product' );

		unset( $counts['auto-draft'], $counts['trash'] );

		return (int) array_sum( array_map( 'intval', $counts ) );
	}

	/**
	 * Bring existing products under the store-wide switch rules, once.
	 *
	 * Before PLUGIN_SINCE the switch ran once over the products that existed then, so
	 * products added later were left off. When the switch is on, one background run
	 * switches those on, and keeps products the merchant switched off by hand off.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return void
	 */
	public static function maybe_migrate(): void {
		if ( get_option( self::VERSION_OPTION ) ) {
			return;
		}

		update_option( self::VERSION_OPTION, '1' );

		if ( self::is_store_wide_enabled() ) {
			self::start_run( true, true, false );
		}
	}

	/**
	 * Products handled by one batch.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return int
	 */
	private static function batch_size(): int {
		/**
		 * Filters how many products one batch of a store-wide Try on change handles.
		 *
		 * @since PLUGIN_SINCE
		 *
		 * @param int $batch_size Products per batch. Default 100.
		 */
		return max( 1, (int) apply_filters( 'tryaura_store_wide_try_on_batch_size', self::DEFAULT_BATCH_SIZE ) );
	}

	/**
	 * Next product IDs after a cursor, in every status but auto-draft.
	 *
	 * Drafts, private, pending and trashed products are included, so none of them keeps a
	 * state the switch no longer gives it.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $after_id Cursor: return IDs above this.
	 * @param int $limit    Maximum number of IDs.
	 *
	 * @return int[]
	 */
	private static function next_product_ids( int $after_id, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ID cursor over every product; each batch needs a fresh read.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status <> 'auto-draft' AND ID > %d ORDER BY ID ASC LIMIT %d",
				$after_id,
				$limit
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Queue a batch with Action Scheduler.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $run_id   Run ID.
	 * @param int    $after_id Cursor.
	 *
	 * @return void
	 */
	private static function queue_batch( string $run_id, int $after_id ): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		WC()->queue()->add(
			self::BATCH_HOOK,
			array(
				'run_id'   => $run_id,
				'after_id' => $after_id,
			),
			'tryaura'
		);
	}

	/**
	 * Cancel batches of earlier runs that have not started yet.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return void
	 */
	private static function cancel_pending_batches(): void {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		// Hook only: with a group, Action Scheduler only cancels jobs without arguments.
		WC()->queue()->cancel_all( self::BATCH_HOOK );
		WC()->queue()->cancel_all( self::LEGACY_BULK_HOOK );
	}
}
