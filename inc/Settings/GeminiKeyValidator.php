<?php
/**
 * Gemini API key test.
 *
 * @package TryAura
 */

namespace Dokan\TryAura\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Tests a Gemini API key with one lightweight, token-free call.
 *
 * The probe lists models (`GET /v1beta/models?pageSize=1`) with the key in the
 * `x-goog-api-key` header, never in the URL. A 200 means Google accepted the
 * key. Any error is mapped to a short reason the admin screen can explain.
 *
 * Listing models costs nothing and doesn't spend quota, so it rarely returns
 * billing or quota errors. Those reasons are still mapped for when Google does
 * return them.
 *
 * @since PLUGIN_SINCE
 */
class GeminiKeyValidator {

	/**
	 * Models endpoint used as the probe.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var string
	 */
	const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models';

	/**
	 * The key is empty.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_EMPTY_KEY = 'empty_key';

	/**
	 * Google rejected the key (wrong, expired, leaked or deleted).
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_INVALID_KEY = 'invalid_key';

	/**
	 * The key's project needs billing (or account verification).
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_BILLING_REQUIRED = 'billing_required';

	/**
	 * The key has used up its quota or hit a rate limit.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_QUOTA_EXCEEDED = 'quota_exceeded';

	/**
	 * The key is valid but not allowed to call the Gemini API.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_PERMISSION_DENIED = 'permission_denied';

	/**
	 * The server could not reach Google.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_NETWORK_ERROR = 'network_error';

	/**
	 * Google answered with a server error.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_SERVICE_UNAVAILABLE = 'service_unavailable';

	/**
	 * Any other error.
	 *
	 * @since PLUGIN_SINCE
	 */
	const REASON_UNKNOWN = 'unknown';

	/**
	 * Reasons that describe the key itself. Anything else (network, quota,
	 * Google outages) may pass on a later try with the same key.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var string[]
	 */
	const KEY_REASONS = array(
		self::REASON_EMPTY_KEY,
		self::REASON_INVALID_KEY,
		self::REASON_BILLING_REQUIRED,
		self::REASON_PERMISSION_DENIED,
	);

	/**
	 * Test a key against the Gemini API.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $api_key The key to test.
	 *
	 * @return array {
	 *     @type bool   $valid       Whether Google accepted the key.
	 *     @type string $reason      One of the REASON_* constants, empty when valid.
	 *     @type string $message     Translated message for the admin, empty when valid.
	 *     @type int    $http_status HTTP status Google returned, 0 when no request was made.
	 * }
	 */
	public function validate( string $api_key ): array {
		$api_key = trim( $api_key );

		if ( '' === $api_key ) {
			return self::failure( self::REASON_EMPTY_KEY );
		}

		$response = wp_remote_get(
			add_query_arg( 'pageSize', 1, self::ENDPOINT ),
			array(
				'timeout' => 15,
				'headers' => array(
					'x-goog-api-key' => $api_key,
					'Accept'         => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::failure( self::REASON_NETWORK_ERROR );
		}

		$http_status = (int) wp_remote_retrieve_response_code( $response );
		$body        = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$body        = is_array( $body ) ? $body : array();

		if ( 200 === $http_status && ! isset( $body['error'] ) ) {
			return array(
				'valid'       => true,
				'reason'      => '',
				'message'     => '',
				'http_status' => $http_status,
			);
		}

		$error = isset( $body['error'] ) && is_array( $body['error'] ) ? $body['error'] : array();

		return self::failure( self::map_error( $http_status, $error ), $http_status );
	}

	/**
	 * Map a Gemini error to a reason.
	 *
	 * Google's REST errors look like `{ "error": { "code": 400, "status":
	 * "INVALID_ARGUMENT", "message": "...", "details": [ { "reason":
	 * "API_KEY_INVALID", ... } ] } }`. Newer endpoints may send a snake_case
	 * string `code` (e.g. `failed_precondition`) instead. The detail `reason`
	 * is checked first, then the status, then the HTTP code.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param int   $http_status HTTP status.
	 * @param array $error       The `error` object of the response body.
	 *
	 * @return string One of the REASON_* constants.
	 */
	public static function map_error( int $http_status, array $error ): string {
		$status  = isset( $error['status'] ) && is_string( $error['status'] ) ? strtoupper( $error['status'] ) : '';
		$code    = isset( $error['code'] ) && is_string( $error['code'] ) ? strtoupper( $error['code'] ) : '';
		$status  = '' !== $status ? $status : $code;
		$message = isset( $error['message'] ) && is_string( $error['message'] ) ? strtolower( $error['message'] ) : '';
		$reasons = array();

		if ( isset( $error['details'] ) && is_array( $error['details'] ) ) {
			foreach ( $error['details'] as $detail ) {
				if ( is_array( $detail ) && isset( $detail['reason'] ) && is_string( $detail['reason'] ) ) {
					$reasons[] = strtoupper( $detail['reason'] );
				}
			}
		}

		if ( array_intersect( $reasons, array( 'API_KEY_INVALID', 'API_KEY_EXPIRED' ) ) ) {
			return self::REASON_INVALID_KEY;
		}

		if ( array_intersect( $reasons, array( 'BILLING_DISABLED', 'BILLING_NOT_ACTIVE', 'FREE_TIER_VERIFICATION_REQUIRED' ) ) ) {
			return self::REASON_BILLING_REQUIRED;
		}

		if ( array_intersect( $reasons, array( 'RATE_LIMIT_EXCEEDED', 'RESOURCE_EXHAUSTED' ) ) ) {
			return self::REASON_QUOTA_EXCEEDED;
		}

		if ( 401 === $http_status || in_array( $status, array( 'UNAUTHENTICATED', 'AUTHENTICATION' ), true ) ) {
			return self::REASON_INVALID_KEY;
		}

		// Google blocks keys reported as leaked (403); the merchant needs a new key.
		if ( false !== strpos( $message, 'leaked' ) ) {
			return self::REASON_INVALID_KEY;
		}

		// "A prerequisite is unmet, such as billing being disabled", prepay credits used up.
		if ( 402 === $http_status || in_array( $status, array( 'FAILED_PRECONDITION', 'PAYMENT_REQUIRED', 'FREE_TIER_VERIFICATION_REQUIRED' ), true ) ) {
			return self::REASON_BILLING_REQUIRED;
		}

		if ( 429 === $http_status || in_array( $status, array( 'RESOURCE_EXHAUSTED', 'RATE_LIMIT_EXCEEDED', 'QUOTA_EXCEEDED', 'TOO_MANY_REQUESTS' ), true ) ) {
			// A quota of 0 means the model has no free tier: the project needs billing.
			// Plain quota messages also say "check your plan and billing details", so
			// the word "billing" alone is not enough here.
			return preg_match( '/limit:\s*0\b/', $message ) ? self::REASON_BILLING_REQUIRED : self::REASON_QUOTA_EXCEEDED;
		}

		if ( 403 === $http_status || 'PERMISSION_DENIED' === $status ) {
			// 403s for a missing billing account or past-due payment mention billing.
			return false !== strpos( $message, 'billing' ) ? self::REASON_BILLING_REQUIRED : self::REASON_PERMISSION_DENIED;
		}

		// A 400 whose message is about the API key, when Google sent no details.
		if ( 400 === $http_status && false !== strpos( $message, 'api key' ) ) {
			return self::REASON_INVALID_KEY;
		}

		if ( 408 === $http_status || $http_status >= 500 ) {
			return self::REASON_SERVICE_UNAVAILABLE;
		}

		return self::REASON_UNKNOWN;
	}

	/**
	 * Whether a reason describes the key itself (as opposed to a passing problem).
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $reason One of the REASON_* constants.
	 *
	 * @return bool
	 */
	public static function is_key_reason( string $reason ): bool {
		return in_array( $reason, self::KEY_REASONS, true );
	}

	/**
	 * Translated message for a reason, shown under the key field.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $reason      One of the REASON_* constants.
	 * @param int    $http_status HTTP status, used in the fallback message.
	 *
	 * @return string
	 */
	public static function get_message( string $reason, int $http_status = 0 ): string {
		switch ( $reason ) {
			case self::REASON_EMPTY_KEY:
				return __( 'Paste your Gemini key first.', 'tryaura' );

			case self::REASON_INVALID_KEY:
				return __( 'Google did not accept this key. Check that you copied all of it, then try again.', 'tryaura' );

			case self::REASON_BILLING_REQUIRED:
				return __( 'Billing is not turned on for this key\'s Google project. Turn on billing in Google AI Studio, then try again.', 'tryaura' );

			case self::REASON_QUOTA_EXCEEDED:
				return __( 'This key has used up its Gemini quota. Wait for the quota to reset or raise it in Google AI Studio, then try again.', 'tryaura' );

			case self::REASON_PERMISSION_DENIED:
				return __( 'This key is not allowed to use the Gemini API. Check the key\'s API restrictions in Google Cloud, then try again.', 'tryaura' );

			case self::REASON_NETWORK_ERROR:
				return __( 'Your site could not reach Google to test the key. Check the server\'s internet connection, then try again.', 'tryaura' );

			case self::REASON_SERVICE_UNAVAILABLE:
				return __( 'Google could not test the key right now. Try again in a few minutes.', 'tryaura' );

			default:
				return sprintf(
					/* translators: %d: HTTP status code returned by Google. */
					__( 'Google could not test this key (error %d). Try again in a few minutes.', 'tryaura' ),
					$http_status
				);
		}
	}

	/**
	 * Build a failed result.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $reason      One of the REASON_* constants.
	 * @param int    $http_status HTTP status, 0 when no request was made.
	 *
	 * @return array
	 */
	private static function failure( string $reason, int $http_status = 0 ): array {
		return array(
			'valid'       => false,
			'reason'      => $reason,
			'message'     => self::get_message( $reason, $http_status ),
			'http_status' => $http_status,
		);
	}
}
