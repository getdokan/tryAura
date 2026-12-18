<?php

namespace Dokan\TryAura\Rest;

use Dokan\TryAura\Settings\GeminiConnection;
use Dokan\TryAura\Settings\GeminiKeyValidator;
use Dokan\TryAura\Settings\Settings;
use Dokan\TryAura\TryAura;
use WP_Error;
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
							'sanitize_callback' => array( Settings::class, 'sanitize' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/gemini/connect',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'connect_gemini' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'apiKey'     => array(
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'imageModel' => array(
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'videoModel' => array(
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/gemini/disconnect',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'disconnect_gemini' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/gemini/verify',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'verify_gemini' ),
					'permission_callback' => array( $this, 'permissions_check' ),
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
	 * The response also carries `gemini_connection`, the stored status of the
	 * saved Gemini key (see GeminiConnection::get_status()). Google is not called.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings(): WP_REST_Response {
		return $this->prepare_settings_response();
	}

	/**
	 * POST callback: update option value.
	 *
	 * Only the sections and keys in the request change; everything else stored
	 * is kept (a screen that saves one section can't reset another). The Gemini
	 * key is not written here: it changes only through `settings/gemini/connect`
	 * and `settings/gemini/disconnect`, which test it first. When the Gemini
	 * settings are read-only, the `google` section is ignored.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 * */
	public function update_settings( WP_REST_Request $request ) {
		$changes = $request->get_param( $this->option_key );

		if ( null === $changes ) {
			// No value provided; return current value without error to be forgiving.
			return $this->prepare_settings_response();
		}

		$changes = is_array( $changes ) ? $changes : array();

		if ( isset( $changes['google'] ) && is_array( $changes['google'] ) ) {
			unset( $changes['google']['apiKey'] );
		}

		if ( Settings::is_gemini_readonly() ) {
			unset( $changes['google'] );
		}

		if ( ! empty( $changes ) ) {
			Settings::update( $changes );
		}

		return $this->prepare_settings_response();
	}

	/**
	 * POST callback: test a Gemini key and save it when Google accepts it.
	 *
	 * Only `google.*` is written. A key that fails the test is not saved, and the
	 * error explains why (wrong key, billing, quota, ...).
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function connect_gemini( WP_REST_Request $request ) {
		if ( Settings::is_gemini_readonly() ) {
			return $this->readonly_error();
		}

		$api_key = trim( (string) $request->get_param( 'apiKey' ) );
		$result  = ( new GeminiKeyValidator() )->validate( $api_key );

		if ( ! $result['valid'] ) {
			// Re-testing the key that is already saved: remember that it failed.
			if ( GeminiConnection::is_saved_key( $api_key ) ) {
				GeminiConnection::record( $api_key, $result );
			}

			return $this->gemini_error( $result );
		}

		$google = array( 'apiKey' => $api_key );

		foreach ( array( 'imageModel', 'videoModel' ) as $field ) {
			$value = $request->get_param( $field );

			if ( null !== $value ) {
				$google[ $field ] = $value;
			}
		}

		Settings::update( array( 'google' => $google ) );
		GeminiConnection::record( $api_key, $result );

		return $this->prepare_settings_response();
	}

	/**
	 * POST callback: remove the saved Gemini key.
	 *
	 * Only `google.apiKey` is cleared; the model choices and every other
	 * setting stay.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function disconnect_gemini() {
		if ( Settings::is_gemini_readonly() ) {
			return $this->readonly_error();
		}

		Settings::update( array( 'google' => array( 'apiKey' => '' ) ) );
		GeminiConnection::clear();

		return $this->prepare_settings_response();
	}

	/**
	 * POST callback: re-test the saved Gemini key and store the result.
	 *
	 * The admin app calls this once, in the background, when the stored status
	 * says `needsCheck` (no result yet for this key, or an old one). It doesn't
	 * change any setting, so it is allowed in read-only mode. A passing problem
	 * (network, quota, Google down) is returned as an error and not stored.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_gemini() {
		$api_key = Settings::get_gemini_api_key();

		if ( '' === $api_key ) {
			return $this->prepare_settings_response();
		}

		$result = ( new GeminiKeyValidator() )->validate( $api_key );

		// The key may have been replaced while Google answered; only store the
		// result if it is still the saved key.
		if ( GeminiConnection::is_saved_key( $api_key ) ) {
			GeminiConnection::record( $api_key, $result );
		}

		if ( ! $result['valid'] && ! GeminiKeyValidator::is_key_reason( $result['reason'] ) ) {
			return $this->gemini_error( $result );
		}

		return $this->prepare_settings_response();
	}

	/**
	 * Settings response shared by every settings route.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return WP_REST_Response
	 */
	protected function prepare_settings_response(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				$this->option_key   => Settings::get(),
				'gemini_connection' => GeminiConnection::get_status(),
			)
		);
	}

	/**
	 * Turn a failed key test into a REST error.
	 *
	 * Always a 400, even when Google is unreachable: some proxies replace 5xx
	 * bodies with their own page, which would hide the message. `data.reason`
	 * says what went wrong.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param array $result Result of GeminiKeyValidator::validate().
	 *
	 * @return WP_Error
	 */
	protected function gemini_error( array $result ): WP_Error {
		$reason = (string) $result['reason'];

		return new WP_Error(
			'tryaura_gemini_' . $reason,
			$result['message'],
			array(
				'status' => 400,
				'reason' => $reason,
			)
		);
	}

	/**
	 * Error returned when the Gemini settings are read-only.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return WP_Error
	 */
	protected function readonly_error(): WP_Error {
		return new WP_Error(
			'tryaura_gemini_settings_readonly',
			__( 'The Gemini settings are read-only on this site.', 'tryaura' ),
			array( 'status' => 403 )
		);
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
