<?php
/**
 * @package TryAura\Tests
 */

namespace Dokan\TryAura\Test\Settings;

use Dokan\TryAura\Settings\GeminiConnection;
use Dokan\TryAura\Test\GeminiFixtures;
use Dokan\TryAura\Test\TryAuraTestCase;

/**
 * Gemini key test, connect, disconnect and stored connection status
 * (`tryaura/v1/settings/gemini/*`). Google is always stubbed (ADR 0002).
 *
 * @covers \Dokan\TryAura\Rest\SettingsController
 * @covers \Dokan\TryAura\Settings\GeminiConnection
 * @covers \Dokan\TryAura\Settings\GeminiKeyValidator
 * @covers \Dokan\TryAura\Settings\Settings
 */
class GeminiKeyTest extends TryAuraTestCase {

	/**
	 * Outgoing Gemini requests captured by capture_gemini_requests().
	 *
	 * @var array<int, array{url: string, args: array}>
	 */
	private $requests = array();

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'tryaura_settings' );
		delete_option( GeminiConnection::OPTION_KEY );
		$this->requests = array();
	}

	/**
	 * Record every Gemini request (runs before the stubs, returns nothing).
	 */
	private function capture_gemini_requests(): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( false !== strpos( (string) $url, 'generativelanguage.googleapis.com' ) ) {
					$this->requests[] = array(
						'url'  => (string) $url,
						'args' => $args,
					);
				}
				return $pre;
			},
			1,
			3
		);
	}

	private function seed_settings(): array {
		$settings = array(
			'google'      => array(
				'apiKey'     => 'saved-key',
				'imageModel' => 'saved-image-model',
				'videoModel' => 'saved-video-model',
			),
			'woocommerce' => array( 'bulkTryOnEenabled' => true ),
			'other'       => array( 'flag' => 'kept' ),
		);
		update_option( 'tryaura_settings', $settings );

		return $settings;
	}

	private function connect( string $api_key, array $extra = array() ) {
		return $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/connect', array_merge( array( 'apiKey' => $api_key ), $extra ) );
	}

	private function status(): array {
		return $this->dispatch( 'GET', '/tryaura/v1/settings' )->get_data()['gemini_connection'];
	}

	// ----- Connect -----

	public function test_connect_saves_a_valid_key_and_reports_connected(): void {
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$response = $this->connect(
			'AIza-valid',
			array(
				'imageModel' => 'gemini-2.5-flash-image',
				'videoModel' => 'veo-3.1',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'AIza-valid', $saved['google']['apiKey'] );
		$this->assertSame( 'gemini-2.5-flash-image', $saved['google']['imageModel'] );
		$this->assertSame( 'veo-3.1', $saved['google']['videoModel'] );

		$data = $response->get_data();
		$this->assertSame( 'AIza-valid', $data['tryaura_settings']['google']['apiKey'] );
		$this->assertSame( 'connected', $data['gemini_connection']['status'] );
		$this->assertFalse( $data['gemini_connection']['needsCheck'] );
		$this->assertNotEmpty( $data['gemini_connection']['checkedAt'] );
	}

	public function test_connect_sends_the_key_in_a_header_not_the_url(): void {
		$this->capture_gemini_requests();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$this->connect( 'AIza-header-only' );

		$this->assertCount( 1, $this->requests );
		$request = $this->requests[0];
		$this->assertStringStartsWith( 'https://generativelanguage.googleapis.com/v1beta/models', $request['url'] );
		$this->assertStringNotContainsString( 'AIza-header-only', $request['url'] );
		$this->assertStringNotContainsString( 'key=', $request['url'] );
		$this->assertSame( 'GET', $request['args']['method'] );
		$this->assertSame( 'AIza-header-only', $request['args']['headers']['x-goog-api-key'] );
	}

	public function test_connect_trims_the_key(): void {
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$this->connect( "  AIza-spaced  \n" );

		$this->assertSame( 'AIza-spaced', get_option( 'tryaura_settings' )['google']['apiKey'] );
	}

	public function test_connect_with_an_empty_key_asks_for_one_and_calls_nothing(): void {
		$this->capture_gemini_requests();
		$before = $this->seed_settings();

		$response = $this->connect( '   ' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'tryaura_gemini_empty_key', $response->get_data()['code'] );
		$this->assertSame( 'Paste your Gemini key first.', $response->get_data()['message'] );
		$this->assertCount( 0, $this->requests );
		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	public function test_connect_rejects_a_wrong_key_and_saves_nothing(): void {
		$before = $this->seed_settings();
		$this->fake_gemini(
			400,
			GeminiFixtures::error_with_reason( 400, 'INVALID_ARGUMENT', 'API_KEY_INVALID', 'API key not valid. Please pass a valid API key.' )
		);

		$response = $this->connect( 'AIza-wrong' );

		$this->assertSame( 400, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'tryaura_gemini_invalid_key', $data['code'] );
		$this->assertSame( 'invalid_key', $data['data']['reason'] );
		$this->assertStringContainsString( 'Google did not accept this key', $data['message'] );
		$this->assertStringNotContainsString( 'AIza-wrong', $data['message'] );
		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	/**
	 * @dataProvider gemini_failures
	 */
	public function test_connect_maps_gemini_failures( int $http_status, array $body, string $reason ): void {
		$before = $this->seed_settings();
		$this->fake_gemini( $http_status, $body );

		$response = $this->connect( 'AIza-new' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $reason, $response->get_data()['data']['reason'] );
		$this->assertSame( $before, get_option( 'tryaura_settings' ), 'A key that fails the test is never saved.' );
	}

	public static function gemini_failures(): array {
		return array(
			'wrong key'           => array( 400, GeminiFixtures::error_with_reason( 400, 'INVALID_ARGUMENT', 'API_KEY_INVALID' ), 'invalid_key' ),
			'wrong key, no info'  => array( 400, GeminiFixtures::error( 400, 'API key not valid. Please pass a valid API key.', 'INVALID_ARGUMENT' ), 'invalid_key' ),
			'unauthenticated'     => array( 401, GeminiFixtures::error( 401, 'Request had invalid authentication credentials.', 'UNAUTHENTICATED' ), 'invalid_key' ),
			'leaked key'          => array( 403, GeminiFixtures::error( 403, 'Your API key was reported as leaked. Please use another API key.', 'PERMISSION_DENIED' ), 'invalid_key' ),
			'billing off'         => array( 400, GeminiFixtures::error( 400, 'Gemini API free tier is not available in your country. Please enable billing on your project in Google AI Studio.', 'FAILED_PRECONDITION' ), 'billing_required' ),
			'billing disabled'    => array( 403, GeminiFixtures::error_with_reason( 403, 'PERMISSION_DENIED', 'BILLING_DISABLED' ), 'billing_required' ),
			'no free tier'        => array( 429, GeminiFixtures::error( 429, 'Quota exceeded for metric: generate_content_free_tier_requests, limit: 0, model: gemini-2.5-flash-image', 'RESOURCE_EXHAUSTED' ), 'billing_required' ),
			'quota used up'       => array( 429, GeminiFixtures::error( 429, 'You exceeded your current quota, please check your plan and billing details.', 'RESOURCE_EXHAUSTED' ), 'quota_exceeded' ),
			'api disabled'        => array( 403, GeminiFixtures::error_with_reason( 403, 'PERMISSION_DENIED', 'SERVICE_DISABLED' ), 'permission_denied' ),
			'google down'         => array( 503, GeminiFixtures::error( 503, 'The service is currently unavailable.', 'UNAVAILABLE' ), 'service_unavailable' ),
			'unexpected 404'      => array( 404, GeminiFixtures::error( 404, 'Not found.', 'NOT_FOUND' ), 'unknown' ),
			'200 with error body' => array( 200, GeminiFixtures::error( 400, 'Odd.', 'INVALID_ARGUMENT' ), 'unknown' ),
		);
	}

	public function test_connect_reports_an_unreachable_google_and_saves_nothing(): void {
		// No stub: the base test case turns every outgoing request into a WP_Error.
		$before = $this->seed_settings();

		$response = $this->connect( 'AIza-new' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'network_error', $response->get_data()['data']['reason'] );
		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	/**
	 * Regression for #2: connecting a key leaves every other setting alone.
	 */
	public function test_connect_keeps_every_other_setting(): void {
		$this->seed_settings();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$this->connect( 'AIza-replacement' );

		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( 'AIza-replacement', $saved['google']['apiKey'] );
		$this->assertSame( 'saved-image-model', $saved['google']['imageModel'], 'Models not sent are kept.' );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
		$this->assertSame( 'kept', $saved['other']['flag'] );
	}

	public function test_a_failed_retest_of_the_saved_key_is_remembered(): void {
		$this->seed_settings();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$this->connect( 'saved-key' );
		$this->assertSame( 'connected', $this->status()['status'] );

		// Registered later at the same priority, so this stub's answer wins.
		$this->fake_gemini( 400, GeminiFixtures::error_with_reason( 400, 'INVALID_ARGUMENT', 'API_KEY_INVALID' ) );

		$this->assertSame( 400, $this->connect( 'saved-key' )->get_status() );

		$status = $this->status();
		$this->assertSame( 'error', $status['status'] );
		$this->assertSame( 'invalid_key', $status['reason'] );
		$this->assertNotEmpty( $status['message'] );
		$this->assertSame( 'saved-key', get_option( 'tryaura_settings' )['google']['apiKey'], 'The saved key stays until it is disconnected.' );
	}

	// ----- Disconnect -----

	/**
	 * Regression for #2: disconnecting removes only the key.
	 */
	public function test_disconnect_removes_only_the_key(): void {
		$this->seed_settings();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$this->connect( 'saved-key' );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/disconnect' );

		$this->assertSame( 200, $response->get_status() );
		$saved = get_option( 'tryaura_settings' );
		$this->assertSame( '', $saved['google']['apiKey'] );
		$this->assertSame( 'saved-image-model', $saved['google']['imageModel'] );
		$this->assertSame( 'saved-video-model', $saved['google']['videoModel'] );
		$this->assertTrue( $saved['woocommerce']['bulkTryOnEenabled'] );
		$this->assertSame( 'kept', $saved['other']['flag'] );
		$this->assertFalse( get_option( GeminiConnection::OPTION_KEY ) );
		$this->assertSame( 'not_connected', $response->get_data()['gemini_connection']['status'] );
	}

	// ----- Read-only -----

	public function test_read_only_blocks_connect_and_disconnect(): void {
		add_filter( 'tryaura_is_gemini_settings_readonly', '__return_true' );
		$this->capture_gemini_requests();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$before = $this->seed_settings();

		$connect = $this->connect( 'AIza-new' );
		$this->assertSame( 403, $connect->get_status() );
		$this->assertSame( 'tryaura_gemini_settings_readonly', $connect->get_data()['code'] );
		$this->assertCount( 0, $this->requests );

		$disconnect = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/disconnect' );
		$this->assertSame( 403, $disconnect->get_status() );

		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	// ----- Permissions -----

	public function test_key_routes_require_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->capture_gemini_requests();
		$before = $this->seed_settings();

		$this->assertSame( 403, $this->connect( 'AIza-new' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/disconnect' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/verify' )->get_status() );

		$this->assertCount( 0, $this->requests );
		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	// ----- Stored status and background re-test -----

	public function test_page_load_status_never_calls_gemini(): void {
		$this->capture_gemini_requests();
		$this->seed_settings();

		$status = $this->status();

		$this->assertSame( 'unverified', $status['status'], 'A key saved before this feature has no result yet.' );
		$this->assertTrue( $status['needsCheck'] );
		$this->assertCount( 0, $this->requests );
	}

	public function test_verify_marks_a_good_saved_key_connected(): void {
		$this->seed_settings();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/verify' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'connected', $response->get_data()['gemini_connection']['status'] );
		$this->assertSame( 'connected', $this->status()['status'] );
		$this->assertFalse( $this->status()['needsCheck'] );
	}

	public function test_verify_marks_a_bad_saved_key_not_connected(): void {
		$this->seed_settings();
		$this->fake_gemini( 400, GeminiFixtures::error_with_reason( 400, 'INVALID_ARGUMENT', 'API_KEY_INVALID' ) );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/verify' );

		$this->assertSame( 200, $response->get_status() );
		$status = $response->get_data()['gemini_connection'];
		$this->assertSame( 'error', $status['status'] );
		$this->assertSame( 'invalid_key', $status['reason'] );
		$this->assertStringContainsString( 'Google did not accept this key', $status['message'] );
	}

	public function test_verify_does_not_store_a_passing_failure(): void {
		// No stub: network blocked.
		$this->seed_settings();

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/verify' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'network_error', $response->get_data()['data']['reason'] );
		$this->assertSame( 'unverified', $this->status()['status'] );
		$this->assertFalse( get_option( GeminiConnection::OPTION_KEY ) );
	}

	public function test_verify_is_allowed_in_read_only_mode(): void {
		add_filter( 'tryaura_is_gemini_settings_readonly', '__return_true' );
		$before = $this->seed_settings();
		$this->fake_gemini( 200, GeminiFixtures::models_list() );

		$response = $this->dispatch( 'POST', '/tryaura/v1/settings/gemini/verify' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'connected', $this->status()['status'] );
		$this->assertSame( $before, get_option( 'tryaura_settings' ) );
	}

	public function test_a_key_changed_elsewhere_is_unverified(): void {
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$this->connect( 'AIza-first' );
		$this->assertSame( 'connected', $this->status()['status'] );

		// E.g. WP-CLI or another plugin swaps the key.
		update_option( 'tryaura_settings', array( 'google' => array( 'apiKey' => 'AIza-second' ) ) );

		$status = $this->status();
		$this->assertSame( 'unverified', $status['status'] );
		$this->assertTrue( $status['needsCheck'] );
	}

	public function test_an_old_result_asks_for_a_recheck(): void {
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$this->connect( 'AIza-valid' );

		$record               = get_option( GeminiConnection::OPTION_KEY );
		$record['checked_at'] = time() - 2 * DAY_IN_SECONDS;
		update_option( GeminiConnection::OPTION_KEY, $record );

		$status = $this->status();
		$this->assertSame( 'connected', $status['status'], 'An old result still shows its last status.' );
		$this->assertTrue( $status['needsCheck'] );
	}

	public function test_the_status_record_never_holds_the_key(): void {
		$this->fake_gemini( 200, GeminiFixtures::models_list() );
		$this->connect( 'AIza-secret' );

		$record = get_option( GeminiConnection::OPTION_KEY );

		$this->assertIsArray( $record );
		$this->assertStringNotContainsString( 'AIza-secret', wp_json_encode( $record ) );
	}
}
