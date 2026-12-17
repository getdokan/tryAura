export function getSettings( state: any ) {
	return state.settings;
}

export function isFetchingSettings( state: any ) {
	return state.isFetching;
}

export function isSavingSettings( state: any ) {
	return state.isSaving;
}

export function getSetting(
	state: any,
	key: string,
	defaultValue: any = null
) {
	const settings = getSettings( state );
	return settings[ key ] !== undefined ? settings[ key ] : defaultValue;
}

/**
 * Stored connection status of the saved Gemini key, or null before the
 * settings are loaded. Select `getSettings()` too, so they get fetched.
 *
 * Shape: `{ status: 'not_connected' | 'connected' | 'error' | 'unverified',
 * reason, message, checkedAt, needsCheck }`.
 *
 * @since PLUGIN_SINCE
 *
 * @param state Store state.
 */
export function getGeminiConnection( state: any ) {
	return state.settings?.gemini_connection ?? null;
}

/**
 * Gemini key request in flight: '' | 'connect' | 'disconnect' | 'verify'.
 *
 * @since PLUGIN_SINCE
 *
 * @param state Store state.
 */
export function getGeminiRequest( state: any ) {
	return state.geminiRequest;
}

/**
 * Why the last background re-test of the saved key failed, or null.
 *
 * @since PLUGIN_SINCE
 *
 * @param state Store state.
 */
export function getGeminiVerifyError( state: any ) {
	return state.geminiVerifyError;
}

/**
 * Whether the saved key was already re-tested during this page load.
 *
 * @since PLUGIN_SINCE
 *
 * @param state Store state.
 */
export function hasAttemptedGeminiVerify( state: any ) {
	return state.geminiVerifyAttempted;
}
