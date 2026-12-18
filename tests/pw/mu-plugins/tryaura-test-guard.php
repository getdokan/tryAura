<?php
/**
 * Plugin Name: TryAura Test Guard
 * Description: Test-environment only. Stubs every Gemini call (so the server-side
 *              try-on path never spends a token), blocks wordpress.org update
 *              checks that stall admin renders, and stores a mock TryAura Pro
 *              license with a mocked Appsero license server. See docs/adr/0002.
 */

// phpcs:disable

// --- Disable auto-updates / update checks (they stall fresh-install admin renders). ---
add_filter( 'automatic_updater_disabled', '__return_true' );
remove_action( 'admin_init', '_maybe_update_core' );
remove_action( 'admin_init', '_maybe_update_plugins' );
remove_action( 'admin_init', '_maybe_update_themes' );

// --- Skip WooCommerce's setup-wizard redirect after activation. ---
// Activating WooCommerce sets the _wc_activation_redirect transient, and on the
// next admin_init WooCommerce redirects to its setup wizard and exits. WP-CLI 3
// runs `plugin` and `theme` commands in the admin context, so that redirect ends
// the first such command silently with exit code 0: wp-env's afterStart
// `wp plugin activate woocommerce tryaura` then never activates tryaura. This
// filter makes WooCommerce drop the transient without redirecting.
add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );

// --- Stub Gemini + block wordpress.org, before any real request goes out. ---
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		// The server-side try-on path calls generativelanguage.googleapis.com —
		// return a canned image so no token is ever spent.
		if ( '' !== $host && false !== strpos( $host, 'generativelanguage.googleapis.com' ) ) {
			return array(
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'body'     => wp_json_encode(
					array(
						'candidates' => array(
							array(
								'content' => array(
									'parts' => array(
										array(
											'inlineData' => array(
												'mimeType' => 'image/png',
												'data'     => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
											),
										),
									),
								),
							),
						),
						'usageMetadata' => array(
							'promptTokenCount'     => 12,
							'candidatesTokenCount' => 34,
							'totalTokenCount'      => 46,
						),
					)
				),
				'headers'  => array(),
			);
		}

		// Fail wordpress.org calls instantly (wp-env already provisioned everything locally).
		if ( '' !== $host && false !== strpos( $host, 'wordpress.org' ) ) {
			return new WP_Error( 'tryaura_test_http_blocked', 'wordpress.org HTTP disabled in test env' );
		}

		// Mock the Appsero license server. Activating Pro schedules Appsero's
		// license check to run on the next page load; against the real server the
		// mock key below fails and Appsero would save status "deactivate" over it.
		// The license check gets a valid answer; every other Appsero call (usage
		// tracking, update checks) is blocked so the test env never reaches it.
		if ( '' !== $host && false !== strpos( $host, 'appsero.com' ) ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );

			if ( false !== strpos( $path, '/license/' ) && '/check' === substr( $path, -6 ) ) {
				return array(
					'response' => array( 'code' => 200, 'message' => 'OK' ),
					'body'     => wp_json_encode(
						array(
							'success'           => true,
							'remaining'         => 1,
							'activation_limit'  => 1,
							'expiry_days'       => false,
							'title'             => 'E2E test license',
							'source_identifier' => 'e2e',
							'recurring'         => false,
						)
					),
					'headers'  => array(),
				);
			}

			return new WP_Error( 'tryaura_test_http_blocked', 'Appsero HTTP disabled in test env' );
		}

		return $pre;
	},
	10,
	3
);

// --- Store a mock TryAura Pro license in the test env. Real activation needs a
// valid key + the Appsero license server; CI has neither. Saving the option Appsero
// reads ({ key, status: 'activate' }) makes is_valid() → true, cascading to
// is_pro_exists() AND loading the Pro feature UI. Written here, before Pro loads,
// because is_valid() caches its answer for the rest of the request. Only runs while
// tryaura-pro is active, so @lite runs (Pro deactivated) are unaffected. The
// Appsero mock above keeps the scheduled license check from overwriting it. ---
if ( in_array( 'tryaura-pro/tryaura-pro.php', (array) get_option( 'active_plugins', array() ), true ) ) {
	$tryaura_e2e_license = get_option( 'tryaura_pro_license' );

	if (
		! is_array( $tryaura_e2e_license )
		|| 'e2e-test-key' !== ( $tryaura_e2e_license['key'] ?? '' )
		|| 'activate' !== ( $tryaura_e2e_license['status'] ?? '' )
	) {
		update_option(
			'tryaura_pro_license',
			array(
				'key'         => 'e2e-test-key',
				'status'      => 'activate',
				'expiry_days' => false,
			),
			false
		);
	}

	unset( $tryaura_e2e_license );
}

// phpcs:enable
