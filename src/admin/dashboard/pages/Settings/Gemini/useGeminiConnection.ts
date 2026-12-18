import { useEffect } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
// @ts-ignore
import { STORE_NAME } from '@tryaura/settings';

/**
 * What the status capsule shows.
 *
 * @since PLUGIN_SINCE
 */
export type GeminiConnectionDisplay =
	| 'connected'
	| 'not_connected'
	| 'checking';

/**
 * Whether the Gemini settings are locked by the
 * `tryaura_is_gemini_settings_readonly` filter.
 *
 * @since PLUGIN_SINCE
 */
export function isGeminiSettingsReadonly(): boolean {
	const value = ( window as any )?.tryAura?.isGeminiSettingsReadonly;

	return String( value ?? '' ) === '1';
}

/**
 * Stored Gemini connection status, plus a one-time background re-test of the
 * saved key when the server says it needs one (no result yet for this key, or
 * an old result). Google is never called on a plain page load otherwise.
 *
 * @since PLUGIN_SINCE
 */
export default function useGeminiConnection() {
	const { connection, request, verifyAttempted, verifyError, fetching } =
		useSelect( ( select ) => {
			const store = select( STORE_NAME );
			// Selecting getSettings() makes sure the settings get fetched.
			store.getSettings();

			return {
				connection: store.getGeminiConnection(),
				request: store.getGeminiRequest(),
				verifyAttempted: store.hasAttemptedGeminiVerify(),
				verifyError: store.getGeminiVerifyError(),
				fetching:
					store.isFetchingSettings() ||
					! store.hasFinishedResolution( 'getSettings' ),
			};
		}, [] );

	const { verifyGeminiConnection } = useDispatch( STORE_NAME );
	const needsCheck = !! connection?.needsCheck;

	useEffect( () => {
		if ( needsCheck && ! verifyAttempted && ! request ) {
			verifyGeminiConnection();
		}
	}, [ needsCheck, verifyAttempted, request, verifyGeminiConnection ] );

	const status: string = connection?.status ?? '';

	let display: GeminiConnectionDisplay = 'not_connected';
	if ( status === 'connected' ) {
		display = 'connected';
	} else if (
		status === 'unverified' &&
		( request === 'verify' || ! verifyAttempted )
	) {
		display = 'checking';
	}

	return {
		connection,
		status,
		display,
		request: request as string,
		verifyError,
		fetching: !! fetching,
	};
}
