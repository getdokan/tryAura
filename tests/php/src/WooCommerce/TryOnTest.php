<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\WooCommerce;

use Dokan\TryAura\Test\TryAuraTestCase;
use Dokan\TryAura\WooCommerce\Frontend\TryOn;
use Dokan\TryAura\WooCommerce\WooCommerce;
use WC_Product_Simple;

/**
 * Storefront try-on: when its assets load, what the script receives, and the
 * return to the product after a login or a new account.
 *
 * @covers \Dokan\TryAura\WooCommerce\Frontend\TryOn
 */
class TryOnTest extends TryAuraTestCase {

	private const HANDLE = 'tryaura-tryon';

	private const DEFAULT_REDIRECT = 'https://example.org/my-account/';

	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}

		// Assets registers the handles only when the build exists.
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script( self::HANDLE, 'https://example.org/tryon.js', array(), '1', true );
		}
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, 'https://example.org/tryon.css', array(), '1' );
		}

		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		wp_dequeue_script( self::HANDLE );
		wp_dequeue_style( self::HANDLE );

		$script = wp_scripts()->query( self::HANDLE );
		if ( $script ) {
			unset( $script->extra['data'] );
		}

		unset( $_GET[ TryOn::REDIRECT_QUERY_ARG ], $_GET[ TryOn::REDIRECT_NONCE_QUERY_ARG ] );
		delete_option( 'woocommerce_enable_myaccount_registration' );

		parent::tear_down();
	}

	/**
	 * Create a published product.
	 *
	 * @param string|null $try_on Try-on meta value, or null to leave it unset.
	 */
	private function create_product( ?string $try_on ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Linen Shirt' );
		$product->set_status( 'publish' );
		$product->save();

		if ( null !== $try_on ) {
			update_post_meta( $product->get_id(), WooCommerce::TRY_ON_META_KEY, $try_on );
		}

		return $product->get_id();
	}

	/**
	 * Load a page and run the try-on enqueue.
	 *
	 * @param string $url Page URL.
	 */
	private function visit( string $url ): void {
		$this->go_to( $url );
		( new TryOn() )->enqueue();
	}

	private function assert_loaded( bool $expected, string $message = '' ): void {
		$this->assertSame( $expected, wp_script_is( self::HANDLE, 'enqueued' ), 'Script. ' . $message );
		$this->assertSame( $expected, wp_style_is( self::HANDLE, 'enqueued' ), 'Style. ' . $message );
	}

	/**
	 * Decoded `window.tryAura`. wp_localize_script() sends scalars as strings.
	 */
	private function script_data(): array {
		$data = (string) wp_scripts()->get_data( self::HANDLE, 'data' );

		$this->assertMatchesRegularExpression( '/var tryAura = (\{.*\});/s', $data );
		preg_match( '/var tryAura = (\{.*\});/s', $data, $matches );

		return (array) json_decode( $matches[1], true );
	}

	/**
	 * Put a return link in the request, the way the guest prompt builds it.
	 *
	 * @param mixed $target URL to return to.
	 * @param mixed $nonce  Nonce, created for a guest when null.
	 */
	private function request_return_to( $target, $nonce = null ): void {
		$_GET[ TryOn::REDIRECT_QUERY_ARG ]       = $target;
		$_GET[ TryOn::REDIRECT_NONCE_QUERY_ARG ] = null === $nonce ? wp_create_nonce( TryOn::REDIRECT_NONCE_ACTION ) : $nonce;
	}

	private function create_customer(): \WP_User {
		return get_user_by( 'id', self::factory()->user->create( array( 'role' => 'customer' ) ) );
	}

	public function test_nothing_loads_on_a_product_with_try_on_off(): void {
		$this->visit( get_permalink( $this->create_product( 'no' ) ) );
		$this->assert_loaded( false, 'Switched off.' );

		$this->visit( get_permalink( $this->create_product( null ) ) );
		$this->assert_loaded( false, 'Never switched on.' );
	}

	public function test_loads_on_a_product_with_try_on_on(): void {
		$this->visit( get_permalink( $this->create_product( 'yes' ) ) );

		$this->assert_loaded( true );
	}

	public function test_nothing_loads_off_product_pages(): void {
		$this->create_product( 'yes' );

		$this->visit( home_url( '/' ) );

		$this->assert_loaded( false );
	}

	public function test_a_filter_can_force_loading(): void {
		add_filter( 'tryaura_tryon_should_enqueue', '__return_true' );

		$this->visit( get_permalink( $this->create_product( 'no' ) ) );

		$this->assert_loaded( true );
	}

	public function test_script_gets_login_state_from_the_page(): void {
		$product_id = $this->create_product( 'yes' );

		$this->visit( get_permalink( $product_id ) );
		$data = $this->script_data();

		$this->assertSame( '', $data['isLoggedIn'], 'Guest.' );
		$this->assertSame( (string) $product_id, $data['productId'] );
		$this->assertNotEmpty( $data['loginUrl'] );
		$this->assertNotEmpty( $data['redirectNonce'] );

		wp_dequeue_script( self::HANDLE );
		unset( wp_scripts()->query( self::HANDLE )->extra['data'] );
		wp_set_current_user( $this->create_customer()->ID );

		$this->visit( get_permalink( $product_id ) );

		$this->assertSame( '1', $this->script_data()['isLoggedIn'], 'Customer.' );
	}

	public function test_create_account_only_when_the_store_allows_registration(): void {
		$product_id = $this->create_product( 'yes' );

		update_option( 'woocommerce_enable_myaccount_registration', 'no' );
		$this->visit( get_permalink( $product_id ) );
		$data = $this->script_data();

		$this->assertSame( '', $data['canRegister'] );
		$this->assertSame( '', $data['registerUrl'] );

		wp_dequeue_script( self::HANDLE );
		unset( wp_scripts()->query( self::HANDLE )->extra['data'] );
		update_option( 'woocommerce_enable_myaccount_registration', 'yes' );

		$this->visit( get_permalink( $product_id ) );
		$data = $this->script_data();

		$this->assertSame( '1', $data['canRegister'] );
		$this->assertSame( $data['loginUrl'], $data['registerUrl'], 'WooCommerce registers on My account.' );
	}

	public function test_a_normal_login_keeps_the_default_redirect(): void {
		// A warning here fails the test: phpunit.xml converts warnings to exceptions.
		$redirect = ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() );

		$this->assertSame( self::DEFAULT_REDIRECT, $redirect );
	}

	public function test_a_half_return_link_keeps_the_default_redirect(): void {
		$_GET[ TryOn::REDIRECT_QUERY_ARG ] = home_url( '/product/linen-shirt/' );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );

		unset( $_GET[ TryOn::REDIRECT_QUERY_ARG ] );
		$_GET[ TryOn::REDIRECT_NONCE_QUERY_ARG ] = wp_create_nonce( TryOn::REDIRECT_NONCE_ACTION );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );
	}

	public function test_a_login_from_try_on_returns_to_the_product(): void {
		$target = add_query_arg( 'tryOnAutoOpen', 'true', get_permalink( $this->create_product( 'yes' ) ) );
		$this->request_return_to( $target );

		// WooCommerce runs the filter before the new login becomes the current user.
		$redirect = ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() );

		$this->assertSame( $target, $redirect );
	}

	public function test_a_non_ascii_product_slug_survives_the_return(): void {
		$target = home_url( '/product/%e0%a6%b6%e0%a6%be%e0%a6%a1%e0%a6%bc%e0%a6%bf/?tryOnAutoOpen=true' );
		$this->request_return_to( $target );

		$redirect = ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() );

		$this->assertSame( $target, $redirect );
	}

	public function test_the_return_link_stays_on_this_site(): void {
		$this->request_return_to( 'https://attacker.example/phish' );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );

		$this->request_return_to( '//attacker.example/phish' );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );
	}

	public function test_the_return_link_needs_a_valid_nonce(): void {
		$this->request_return_to( home_url( '/product/linen-shirt/' ), 'not-a-nonce' );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );
	}

	public function test_array_values_are_ignored(): void {
		$this->request_return_to( array( home_url( '/' ) ), array( 'x' ) );

		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->redirect_to_try_on( self::DEFAULT_REDIRECT, $this->create_customer() ) );
	}

	public function test_a_new_account_from_try_on_returns_to_the_product(): void {
		$target = add_query_arg( 'tryOnAutoOpen', 'true', get_permalink( $this->create_product( 'yes' ) ) );
		$this->request_return_to( $target );

		$try_on = new TryOn();
		$try_on->capture_return_url(); // wp_loaded, before WooCommerce handles the form.

		// wc_set_customer_auth_cookie() makes the new customer the current user before the filter.
		wp_set_current_user( $this->create_customer()->ID );

		$this->assertSame( $target, $try_on->registration_redirect_to_try_on( self::DEFAULT_REDIRECT ) );

		// Read only after the switch, the guest nonce no longer verifies.
		$this->assertSame( self::DEFAULT_REDIRECT, ( new TryOn() )->registration_redirect_to_try_on( self::DEFAULT_REDIRECT ) );
	}

	public function test_a_normal_new_account_keeps_the_default_redirect(): void {
		$try_on = new TryOn();
		$try_on->capture_return_url();

		$this->assertSame( self::DEFAULT_REDIRECT, $try_on->registration_redirect_to_try_on( self::DEFAULT_REDIRECT ) );
	}
}
