<?php

namespace Dokan\TryAura\WooCommerce;

use Dokan\TryAura\TryAura;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WooCommerce Integration class.
 *
 * @since 1.0.0
 */
class WooCommerce {

	/**
	 * Meta key for try-on visibility.
	 *
	 * @since 1.0.0
	 */
	public const TRY_ON_META_KEY = '_tryaura_try_on_enabled';

	/**
	 * Class constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Add product list column.
		add_filter( 'manage_edit-product_columns', array( $this, 'add_product_column' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_product_column' ), 10, 2 );

		// Enqueue admin scripts for the toggle.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// AJAX handler for the toggle.
		add_action( 'wp_ajax_tryaura_toggle_try_on', array( $this, 'toggle_try_on_ajax' ) );

		// Action Scheduler handler for bulk update.
		add_action( 'tryaura_bulk_update_products_try_on', array( $this, 'bulk_update_products_try_on' ), 10, 2 );

		// Store-wide Try on switch: new products and the background run.
		$container = TryAura::container();
		if ( $container->has( 'product_try_on' ) ) {
			$container->get( 'product_try_on' );
		}
	}

	/**
	 * Add "Try-on" column to product list.
	 *
	 * @since 1.0.0
	 *
	 * @param array $columns The existing columns.
	 *
	 * @return array Modified columns.
	 */
	public function add_product_column( array $columns ): array {
		$new_columns = array();
		foreach ( $columns as $key => $column ) {
			$new_columns[ $key ] = $column;
			if ( 'featured' === $key ) {
				$new_columns['tryaura_try_on'] = __( 'Try-on', 'tryaura' );
			}
		}
		return $new_columns;
	}

	/**
	 * Render the "Try-on" column content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $column The column name.
	 * @param int    $product_id The product ID.
	 **/
	public function render_product_column( string $column, int $product_id ): void {
		if ( 'tryaura_try_on' !== $column ) {
			return;
		}

		$checked = ProductTryOn::is_enabled( $product_id );

		$switch_template = TRYAURA_DIR . '/templates/products/tryon-switch.php';
		if ( file_exists( $switch_template ) ) {
			include $switch_template;
		}
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( 'edit.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		$asset_file = TRYAURA_DIR . '/build/admin/woocommerce-products-list.asset.php';
		$deps       = array( 'jquery' );
		$version    = '1.0.0';

		if ( file_exists( $asset_file ) ) {
			$asset   = include $asset_file;
			$deps    = $asset['dependencies'] ?? $deps;
			$version = $asset['version'] ?? $version;
		}

		$script_url = plugins_url( 'build/admin/woocommerce-products-list.js', TRYAURA_FILE );
		wp_enqueue_script( 'tryaura-woo-products', $script_url, $deps, $version, true );

		wp_localize_script(
			'tryaura-woo-products',
			'tryAuraWoo',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'tryaura_toggle_nonce' ),
			)
		);

		$css_path = TRYAURA_DIR . '/build/admin/style-woocommerce-products-list.css';
		if ( file_exists( $css_path ) ) {
			$css_url = plugins_url( 'build/admin/style-woocommerce-products-list.css', TRYAURA_FILE );
			wp_enqueue_style( 'tryaura-woo-products', $css_url, array(), $version );
		}
	}

	/**
	 * Toggle try-on visibility via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function toggle_try_on_ajax(): void {
		check_ajax_referer( 'tryaura_toggle_nonce', 'nonce' );

		// phpcs:ignore WordPress.WP.Capabilities.Unknown
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'tryaura' ) ) );
		}

		$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
		$enabled    = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) ? 'yes' : 'no';

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'tryaura' ) ) );
		}

		// Switched by hand: store-wide changes leave this product alone from now on.
		ProductTryOn::set_by_hand( $product_id, 'yes' === $enabled );

		wp_send_json_success( array( 'enabled' => $enabled ) );
	}

	/**
	 * Bulk update products try-on visibility.
	 *
	 * Handles jobs queued before PLUGIN_SINCE. Products switched by hand are left alone.
	 *
	 * @param array  $product_ids Array of product IDs.
	 * @param string $enabled 'yes' or 'no'.
	 */
	public function bulk_update_products_try_on( array $product_ids, string $enabled ): void {
		if ( empty( $product_ids ) ) {
			return;
		}

		foreach ( $product_ids as $product_id ) {
			ProductTryOn::apply_store_wide( (int) $product_id, 'yes' === $enabled );
		}
	}

	/**
	 * Extract YouTube video ID from URL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url URL.
	 *
	 * @return string|bool
	 */
	public function get_youtube_id( string $url ) {
		$pattern = '/(?:youtube(?:-nocookie)?\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?|shorts)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i';
		if ( preg_match( $pattern, $url, $match ) ) {
			return $match[1];
		}
		return false;
	}
}
