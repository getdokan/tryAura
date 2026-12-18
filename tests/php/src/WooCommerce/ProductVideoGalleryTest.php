<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\WooCommerce;

use Dokan\TryAura\Test\TryAuraTestCase;
use Dokan\TryAura\WooCommerce\Admin\ProductGalleryVideo;
use Dokan\TryAura\WooCommerce\Frontend\ProductVideoGallery;
use WC_Product_Simple;

/**
 * The product video gallery script loads only on products with a TryAura video.
 *
 * @covers \Dokan\TryAura\WooCommerce\Frontend\ProductVideoGallery
 */
class ProductVideoGalleryTest extends TryAuraTestCase {

	private const HANDLE = 'tryaura-product-video-frontend';

	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
	}

	public function tear_down(): void {
		wp_dequeue_script( self::HANDLE );
		wp_dequeue_style( self::HANDLE );
		wp_deregister_script( self::HANDLE );
		wp_deregister_style( self::HANDLE );

		parent::tear_down();
	}

	/**
	 * Create a published product.
	 *
	 * @param mixed $videos Video meta value, or null to leave it unset.
	 */
	private function create_product( $videos = null ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Linen Shirt' );
		$product->set_status( 'publish' );
		$product->save();

		if ( null !== $videos ) {
			update_post_meta( $product->get_id(), ProductGalleryVideo::VIDEO_META_KEY, $videos );
		}

		return $product->get_id();
	}

	/**
	 * Load a page and run the video gallery enqueue.
	 *
	 * @param string $url Page URL.
	 */
	private function visit( string $url ): void {
		$this->go_to( $url );
		( new ProductVideoGallery() )->enqueue_assets();
	}

	private function youtube_video(): array {
		return array(
			123 => array(
				'url'      => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
				'platform' => 'youtube',
			),
		);
	}

	public function test_nothing_loads_on_a_product_without_a_video(): void {
		$this->visit( get_permalink( $this->create_product() ) );
		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ), 'No meta.' );

		$this->visit( get_permalink( $this->create_product( array( 123 => array( 'url' => '' ) ) ) ) );
		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ), 'Video without a URL.' );

		$this->visit( get_permalink( $this->create_product( 'not-an-array' ) ) );
		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ), 'Broken meta.' );
	}

	public function test_loads_on_a_product_with_a_video(): void {
		$this->visit( get_permalink( $this->create_product( $this->youtube_video() ) ) );

		$this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( 'tryAuraVideoData', (string) wp_scripts()->get_data( self::HANDLE, 'data' ) );
	}

	public function test_nothing_loads_off_product_pages(): void {
		$this->create_product( $this->youtube_video() );

		$this->visit( home_url( '/' ) );

		$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ) );
	}

	public function test_a_filter_can_force_loading(): void {
		add_filter( 'tryaura_product_video_should_enqueue', '__return_true' );

		$this->visit( get_permalink( $this->create_product() ) );

		$this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );
	}

	public function test_has_video(): void {
		$gallery = new ProductVideoGallery();

		$this->assertTrue( $gallery->has_video( $this->create_product( $this->youtube_video() ) ) );
		$this->assertFalse( $gallery->has_video( $this->create_product() ) );
		$this->assertFalse( $gallery->has_video( 999999 ) );
	}
}
