<?php
/**
 * Plugin settings storage.
 *
 * @package TryAura
 */

namespace Dokan\TryAura\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Reads, sanitizes and merges the `tryaura_settings` option.
 *
 * Every write goes through a merge: only the sections and keys a caller sends
 * are changed, everything else stored in the option is kept. This is what keeps
 * saving one screen (e.g. the Gemini key) from resetting another (e.g. Bulk
 * Try-On).
 *
 * @since PLUGIN_SINCE
 */
class Settings {

	/**
	 * Option name that stores the plugin settings.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var string
	 */
	const OPTION_KEY = 'tryaura_settings';

	/**
	 * Known keys and their types, per section.
	 *
	 * Keys not listed here are kept and sanitized as text, so a section or key
	 * added by another feature is never dropped on save.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @var array<string, array<string, string>>
	 */
	const SCHEMA = array(
		'google'      => array(
			'apiKey'     => 'string',
			'imageModel' => 'string',
			'videoModel' => 'string',
		),
		'woocommerce' => array(
			'bulkTryOnEenabled' => 'boolean',
		),
	);

	/**
	 * Get the stored settings.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return array
	 */
	public static function get(): array {
		$value = get_option( self::OPTION_KEY, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Get the saved Gemini API key.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return string
	 */
	public static function get_gemini_api_key(): string {
		$settings = self::get();

		return isset( $settings['google']['apiKey'] ) && is_string( $settings['google']['apiKey'] )
			? $settings['google']['apiKey']
			: '';
	}

	/**
	 * Whether the Gemini settings are read-only on this site.
	 *
	 * Same filter the admin app reads to lock the Gemini screen.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @return bool
	 */
	public static function is_gemini_readonly(): bool {
		/** This filter is documented in inc/Admin/Admin.php */
		return (bool) apply_filters( 'tryaura_is_gemini_settings_readonly', false );
	}

	/**
	 * Sanitize a (partial) settings array.
	 *
	 * Known keys are cast to their type (booleans stay booleans), unknown keys
	 * are kept and sanitized as text.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param mixed $value Raw settings.
	 *
	 * @return array
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $value as $section => $fields ) {
			if ( ! is_array( $fields ) ) {
				// A known section must stay an array; a scalar would wipe it on merge.
				if ( ! isset( self::SCHEMA[ $section ] ) ) {
					$sanitized[ $section ] = map_deep( $fields, 'sanitize_text_field' );
				}
				continue;
			}

			$sanitized[ $section ] = array();

			foreach ( $fields as $field => $field_value ) {
				$type = self::SCHEMA[ $section ][ $field ] ?? '';

				if ( 'boolean' === $type ) {
					$sanitized[ $section ][ $field ] = rest_sanitize_boolean( $field_value );
				} elseif ( 'string' === $type ) {
					$sanitized[ $section ][ $field ] = is_scalar( $field_value ) ? sanitize_text_field( (string) $field_value ) : '';
				} else {
					$sanitized[ $section ][ $field ] = map_deep( $field_value, 'sanitize_text_field' );
				}
			}
		}

		return $sanitized;
	}

	/**
	 * Merge a sanitized partial settings array into the stored settings.
	 *
	 * Sections are merged key by key: keys present in `$changes` replace the
	 * stored ones, every other section and key is left as it is.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param array $current Stored settings.
	 * @param array $changes Sanitized partial settings.
	 *
	 * @return array
	 */
	public static function merge( array $current, array $changes ): array {
		foreach ( $changes as $section => $fields ) {
			if ( is_array( $fields ) && isset( $current[ $section ] ) && is_array( $current[ $section ] ) ) {
				$current[ $section ] = array_replace( $current[ $section ], $fields );
			} else {
				$current[ $section ] = $fields;
			}
		}

		return $current;
	}

	/**
	 * Sanitize a partial settings array, merge it into the stored settings and save.
	 *
	 * @since PLUGIN_SINCE
	 *
	 * @param array $changes Raw partial settings, e.g. `array( 'woocommerce' => array( 'bulkTryOnEenabled' => true ) )`.
	 *
	 * @return array The saved settings.
	 */
	public static function update( array $changes ): array {
		$settings = self::merge( self::get(), self::sanitize( $changes ) );

		update_option( self::OPTION_KEY, $settings );

		return $settings;
	}
}
