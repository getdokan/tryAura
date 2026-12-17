<?php
/**
 * Stored Gemini connection status.
 *
 * @package TryAura
 */

namespace Dokan\TryAura\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Remembers the result of the last Gemini key test, so the settings screens can
 * show Connected / Not Connected without calling Google on every page load.
 *
 * The record lives in its own non-autoloaded option, `tryaura_gemini_connection`,
 * and holds a fingerprint of the key it was made for (never the key itself),
 * the outcome and a timestamp. A record only counts while it matches the key
 * that is saved now, so a key changed any other way (WP-CLI, another plugin,
 * a database edit) shows up as "unverified" and is tested again.
 *
 * Statuses:
 * - `not_connected` No key saved.
 * - `connected`     The saved key passed its last test.
 * - `error`         The saved key failed its last test for a reason about the key
 *                   (wrong key, billing, permissions).
 * - `unverified`    A key is saved but has no test result yet (saved before this
 *                   feature existed, or changed outside the Connect screen).
 *
 * `needsCheck` is true for `unverified` and for results older than the check
 * interval (one day by default). The admin app then re-tests the saved key once,
 * in the background, through `POST tryaura/v1/settings/gemini/verify`.
 *
 * @since PLUGIN_SINCE
 */
class GeminiConnection {

	/**
	 * Option that stores the last test result.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var string
	 */
	const OPTION_KEY = 'tryaura_gemini_connection';

	const STATUS_NOT_CONNECTED = 'not_connected';
	const STATUS_CONNECTED     = 'connected';
	const STATUS_ERROR         = 'error';
	const STATUS_UNVERIFIED    = 'unverified';

	/**
	 * Connection status of the saved key, as sent to the admin app.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return array {
	 *     @type string      $status     One of the STATUS_* constants.
	 *     @type string      $reason     Failure reason (GeminiKeyValidator::REASON_*), empty unless `error`.
	 *     @type string      $message    Translated failure message, empty unless `error`.
	 *     @type string|null $checkedAt  When the key was last tested (ISO 8601, UTC), null if never.
	 *     @type bool        $needsCheck Whether the admin app should re-test the saved key.
	 * }
	 */
	public static function get_status(): array {
		$api_key = Settings::get_gemini_api_key();

		if ( '' === $api_key ) {
			return self::status( self::STATUS_NOT_CONNECTED );
		}

		$record = self::get_record();

		if ( empty( $record ) || ! hash_equals( (string) $record['key_hash'], self::fingerprint( $api_key ) ) ) {
			return self::status( self::STATUS_UNVERIFIED, '', null, true );
		}

		$checked_at = (int) $record['checked_at'];

		/**
		 * How long a stored Gemini key test result is trusted before the admin
		 * app re-tests the saved key (in seconds). Return 0 to never re-test.
		 *
		 * @since PLUGIN_SINCE
		 *
		 * @param int $interval Default one day.
		 */
		$interval = (int) apply_filters( 'tryaura_gemini_connection_check_interval', DAY_IN_SECONDS );
		$is_stale = $interval > 0 && ( time() - $checked_at ) > $interval;

		if ( self::STATUS_CONNECTED === $record['status'] ) {
			return self::status( self::STATUS_CONNECTED, '', $checked_at, $is_stale );
		}

		return self::status( self::STATUS_ERROR, (string) $record['reason'], $checked_at, $is_stale );
	}

	/**
	 * Store a test result for a key.
	 *
	 * Passing problems (network, quota, Google outages) are not stored: they say
	 * nothing about the key, and storing them would hide a good key's status.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $api_key The key that was tested.
	 * @param array  $result  Result of GeminiKeyValidator::validate().
	 *
	 * @return bool Whether the result was stored.
	 */
	public static function record( string $api_key, array $result ): bool {
		$valid  = ! empty( $result['valid'] );
		$reason = isset( $result['reason'] ) ? (string) $result['reason'] : '';

		if ( ! $valid && ! GeminiKeyValidator::is_key_reason( $reason ) ) {
			return false;
		}

		update_option(
			self::OPTION_KEY,
			array(
				'key_hash'   => self::fingerprint( $api_key ),
				'status'     => $valid ? self::STATUS_CONNECTED : self::STATUS_ERROR,
				'reason'     => $valid ? '' : $reason,
				'checked_at' => time(),
			),
			false
		);

		return true;
	}

	/**
	 * Forget the stored test result.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Whether a key matches the saved key.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $api_key Key to compare.
	 *
	 * @return bool
	 */
	public static function is_saved_key( string $api_key ): bool {
		$saved = Settings::get_gemini_api_key();

		return '' !== $saved && hash_equals( $saved, $api_key );
	}

	/**
	 * One-way fingerprint of a key, so the record never holds the key itself.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string $api_key The key.
	 *
	 * @return string
	 */
	private static function fingerprint( string $api_key ): string {
		return wp_hash( $api_key );
	}

	/**
	 * Read the stored record.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return array Empty when missing or malformed.
	 */
	private static function get_record(): array {
		$record = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $record ) || ! isset( $record['key_hash'], $record['status'], $record['checked_at'] ) ) {
			return array();
		}

		return $record;
	}

	/**
	 * Build a status array.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param string   $status      One of the STATUS_* constants.
	 * @param string   $reason      Failure reason.
	 * @param int|null $checked_at  Unix time of the last test.
	 * @param bool     $needs_check Whether to re-test.
	 *
	 * @return array
	 */
	private static function status( string $status, string $reason = '', ?int $checked_at = null, bool $needs_check = false ): array {
		return array(
			'status'     => $status,
			'reason'     => $reason,
			'message'    => '' !== $reason ? GeminiKeyValidator::get_message( $reason ) : '',
			'checkedAt'  => null !== $checked_at ? gmdate( 'c', $checked_at ) : null,
			'needsCheck' => $needs_check,
		);
	}
}
