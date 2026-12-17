<?php

namespace Dokan\TryAura\Rest;

use Dokan\TryAura\TryAura;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Custom REST controller for TryAura settings.
 *
 * @since 1.0.0
 */
class SettingsController {
	/**
	 * REST API namespace.
	 *
	 * @since 1.0.0
	 *
	 * @var string api namespace.
	 */
	protected string $namespace = 'tryaura/v1';

	/**
	 * REST API base.
	 *
	 * @since 1.0.0
	 *
	 * @var string  rest base.
	 */
	protected string $rest_base = 'settings';

	/**
	 * Option key for settings.
	 *
	 * @since 1.0.0
	 *
	 * @var string option key.
	 */
	protected string $option_key = 'tryaura_settings';

	/**
	 * Class constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						$this->option_key => array(
							'type'              => 'object',
							'required'          => false,
							'sanitize_callback' => function ( $value ) {
								if ( ! is_array( $value ) ) {
									return array();
								}
								return map_deep( $value, 'sanitize_text_field' );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk-try-on',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'bulk_try_on' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'enabled' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Simple permissions check: only admins (manage_options).
	 *
	 * @since 1.0.0
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET callback: return current option value.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings(): WP_REST_Response {
		$value = get_option( $this->option_key, array() );
		return new WP_REST_Response( array( $this->option_key => $value ) );
	}

	/**
	 * POST callback: update option value.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 * */
	public function update_settings( WP_REST_Request $request ) {
		$new_value = $request->get_param( $this->option_key );

		if ( null === $new_value ) {
			// No value provided; return current value without error to be forgiving.
			$current = get_option( $this->option_key, array() );
			return new WP_REST_Response( array( $this->option_key => $current ) );
		}

		// Sanitize the new value recursively.
		$new_value = map_deep( $new_value, 'sanitize_text_field' );
		update_option( $this->option_key, $new_value );

		return new WP_REST_Response( array( $this->option_key => $new_value ) );
	}

	/**
	 * Save the store-wide Try on switch and apply it to every product.
	 *
	 * Switching on gives every product Try on, except products switched off by hand, and
	 * new products get it too. Switching off only turns Try on off for products that had it
	 * from the switch. Small stores finish in this request; larger ones finish in batches
	 * in the background.
	 *
	 * @since 1.0.0
	 * @since PLUGIN_SINCE Saves the switch, keeps products switched by hand, covers products of
	 *                     every status, and runs in batches that queue each other.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function bulk_try_on( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			return new WP_REST_Response(
				array(
					'message' => __( 'WooCommerce is not active.', 'tryaura' ),
				),
				400
			);
		}

		$enabled = rest_sanitize_boolean( $request->get_param( 'enabled' ) );

		\Dokan\TryAura\WooCommerce\ProductTryOn::set_store_wide_enabled( $enabled );

		$run   = \Dokan\TryAura\WooCommerce\ProductTryOn::start_run( $enabled );
		$done  = ! empty( $run['done'] );
		$count = \Dokan\TryAura\WooCommerce\ProductTryOn::count_products();

		return new WP_REST_Response(
			array(
				'message' => $this->get_bulk_try_on_message( $enabled, $done, $count ),
				'enabled' => $enabled,
				'done'    => $done,
				'count'   => $count,
			),
			200
		);
	}

	/**
	 * Result message for the store-wide Try on switch.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param bool $enabled Whether the switch was turned on.
	 * @param bool $done    Whether every product was already updated.
	 * @param int  $count   Number of products the change covers.
	 *
	 * @return string
	 */
	private function get_bulk_try_on_message( bool $enabled, bool $done, int $count ): string {
		if ( $done && $enabled ) {
			return __( 'Try on is now on for all products, except ones you switched off yourself. New products get it too.', 'tryaura' );
		}

		if ( $done ) {
			return __( 'Try on is now off for products that had it from this setting. Products you switched on yourself keep it.', 'tryaura' );
		}

		if ( $enabled ) {
			return sprintf(
				/* translators: %s: number of products. */
				_n(
					'Enabling Try on across %s product in the background. Products you switched off yourself stay off.',
					'Enabling Try on across %s products in the background. Products you switched off yourself stay off.',
					$count,
					'tryaura'
				),
				number_format_i18n( $count )
			);
		}

		return sprintf(
			/* translators: %s: number of products. */
			_n(
				'Disabling Try on across %s product in the background. Products you switched on yourself keep it.',
				'Disabling Try on across %s products in the background. Products you switched on yourself keep it.',
				$count,
				'tryaura'
			),
			number_format_i18n( $count )
		);
	}
}
