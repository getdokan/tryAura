<?php

namespace Dokan\TryAura\WooCommerce\Frontend;

use Dokan\TryAura\TryAura;
use Dokan\TryAura\WooCommerce\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Registers and enqueues the Frontend Try-On UI assets on single product pages.
 *
 * @since 1.0.0
 */
class TryOn {

	/**
	 * Query arg that carries the product page to return to after login.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const REDIRECT_QUERY_ARG = 'tryaura_redirect_to';

	/**
	 * Query arg that carries the nonce for the return link.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const REDIRECT_NONCE_QUERY_ARG = '_tryaura_nonce';

	/**
	 * Nonce action for the return link.
	 *
	 * @since PLUGIN_SINCE
	 */
	public const REDIRECT_NONCE_ACTION = 'tryaura_redirect_to_nonce';

	/**
	 * Return URL read from the request, or null when not read yet.
	 *
	 * The nonce is created for a guest. WooCommerce makes a new customer the
	 * current user before `woocommerce_registration_redirect` runs, so the
	 * URL is read on `wp_loaded`, while the shopper is still a guest.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var string|null
	 */
	private $return_url = null;

	/**
	 * Class constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		// WooCommerce handles the login and register forms on wp_loaded, priority 20.
		add_action( 'wp_loaded', array( $this, 'capture_return_url' ), 5 );
		add_filter( 'woocommerce_login_redirect', array( $this, 'redirect_to_try_on' ), 10, 2 );
		add_filter( 'woocommerce_registration_redirect', array( $this, 'registration_redirect_to_try_on' ) );
	}

	/**
	 * Enqueue the Try-On UI only on product pages with Try on switched on.
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product_id = (int) get_queried_object_id();
		if ( ! $product_id ) {
			return;
		}

		/**
		 * Filters whether the try-on script and style load on this product page.
		 *
		 * Return true to load them on a product where Try on is switched off.
		 *
		 * @since PLUGIN_SINCE
		 *
		 * @param bool $should_enqueue Whether Try on is switched on for the product.
		 * @param int  $product_id     Product ID.
		 */
		if ( ! apply_filters( 'tryaura_tryon_should_enqueue', $this->is_try_on_enabled( $product_id ), $product_id ) ) {
			return;
		}

		// Localize data for the frontend app.
		wp_localize_script( 'tryaura-tryon', 'tryAura', $this->get_script_data( $product_id ) );

		wp_enqueue_style( 'tryaura-tryon' );
		wp_enqueue_script( 'tryaura-tryon' );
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
	public function is_try_on_enabled( int $product_id ): bool {
		$enabled = get_post_meta( $product_id, WooCommerce::TRY_ON_META_KEY, true );

		// Off unless switched on.
		return ! empty( $enabled ) && 'no' !== $enabled;
	}

	/**
	 * Data passed to the try-on script as `window.tryAura`.
	 *
	 * Login state comes from here, so the script never asks the REST API
	 * who the visitor is.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return array
	 */
	public function get_script_data( int $product_id ): array {
		$login_url    = $this->get_login_url();
		$can_register = $this->can_register();

		$data = array(
			'restUrl'       => esc_url_raw( rest_url() ),
			'tryonNonce'    => wp_create_nonce( 'tryon_nonce' ),
			'redirectNonce' => wp_create_nonce( self::REDIRECT_NONCE_ACTION ),
			'productId'     => $product_id,
			'loginUrl'      => esc_url_raw( $login_url ),
			'registerUrl'   => $can_register ? esc_url_raw( $login_url ) : '',
			'canRegister'   => $can_register,
			'isLoggedIn'    => is_user_logged_in(),
			'hasPro'        => (bool) TryAura::is_pro_exists(),
		);

		/**
		 * Filters the data passed to the storefront try-on script.
		 *
		 * @since PLUGIN_SINCE
		 *
		 * @param array $data       Script data, read as `window.tryAura`.
		 * @param int   $product_id Product ID.
		 */
		return apply_filters( 'tryaura_tryon_script_data', $data, $product_id );
	}

	/**
	 * Whether a guest can create an account and come back to the product.
	 *
	 * Only WooCommerce's My account registration logs the new customer in
	 * and runs the return redirect. WordPress registration (wp-login.php)
	 * does neither, so `users_can_register` alone does not count.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return bool
	 */
	private function can_register(): bool {
		return 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
	}

	/**
	 * If WooCommerce is active, redirect to account login page or WordPress login page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Login URL.
	 */
	private function get_login_url() {
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			return wc_get_page_permalink( 'myaccount' );
		}

		return wp_login_url();
	}

	/**
	 * Read the return URL while the shopper is still a guest.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return void
	 */
	public function capture_return_url(): void {
		$this->return_url = $this->read_return_url();
	}

	/**
	 * Redirect to Try-On page after login if the parameter is set.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $redirect the redirect URL.
	 * @param \WP_User $user the logged in user.
	 *
	 * @return string Redirect URL.
	 */
	public function redirect_to_try_on( $redirect, $user ) {
		$return_url = $this->get_return_url();

		if ( '' === $return_url || ! user_can( $user, 'read' ) ) {
			return $redirect;
		}

		return $return_url;
	}

	/**
	 * Redirect to Try-On page after a new account is created from the try-on prompt.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $redirect The redirect URL.
	 *
	 * @return string Redirect URL.
	 */
	public function registration_redirect_to_try_on( $redirect ) {
		$return_url = $this->get_return_url();

		return '' !== $return_url ? $return_url : $redirect;
	}

	/**
	 * The return URL for this request, read once.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return string Same-site URL, or an empty string.
	 */
	private function get_return_url(): string {
		if ( null === $this->return_url ) {
			$this->return_url = $this->read_return_url();
		}

		return $this->return_url;
	}

	/**
	 * Read and check the return URL in the current request.
	 *
	 * A login that did not start from Try on has no return URL, and reads
	 * nothing. The URL must carry a valid nonce and stay on this site.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return string Same-site URL, or an empty string when missing or invalid.
	 */
	private function read_return_url(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The link carries its own nonce, verified below.
		if (
			! isset( $_GET[ self::REDIRECT_QUERY_ARG ], $_GET[ self::REDIRECT_NONCE_QUERY_ARG ] )
			|| ! is_string( $_GET[ self::REDIRECT_QUERY_ARG ] )
			|| ! is_string( $_GET[ self::REDIRECT_NONCE_QUERY_ARG ] )
		) {
			return '';
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET[ self::REDIRECT_NONCE_QUERY_ARG ] ) );
		// esc_url_raw() keeps percent-encoded characters, which sanitize_text_field() strips from non-ASCII product slugs.
		$target = esc_url_raw( wp_unslash( $_GET[ self::REDIRECT_QUERY_ARG ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $target || ! wp_verify_nonce( $nonce, self::REDIRECT_NONCE_ACTION ) ) {
			return '';
		}

		// Same-site only: anything else falls back to an empty string.
		return wp_validate_redirect( $target, '' );
	}
}
