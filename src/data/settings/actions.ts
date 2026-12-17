import * as actionTypes from './action-types';

/**
 * Which Gemini key request is in flight, if any.
 *
 * @since PLUGIN_SINCE
 */
export type GeminiRequest = '' | 'connect' | 'disconnect' | 'verify';

/**
 * A failed Gemini key request, as returned by the settings REST routes.
 *
 * `reason` is one of `empty_key`, `invalid_key`, `billing_required`,
 * `quota_exceeded`, `permission_denied`, `network_error`,
 * `service_unavailable`, `unknown`, or a REST error code.
 *
 * @since PLUGIN_SINCE
 */
export interface GeminiError {
	reason: string;
	message: string;
}

/**
 * Result of a Gemini key action. The actions never throw.
 *
 * @since PLUGIN_SINCE
 */
export type GeminiResult =
	| { success: true; settings: any }
	| { success: false; error: GeminiError };

export function setSettings( settings: any ) {
	return {
		type: actionTypes.SET_SETTINGS,
		settings,
	};
}

export function setIsFetching( isFetching: boolean ) {
	return {
		type: actionTypes.SET_IS_FETCHING,
		isFetching,
	};
}

export function setIsSaving( isSaving: boolean ) {
	return {
		type: actionTypes.SET_IS_SAVING,
		isSaving,
	};
}

/**
 * @since PLUGIN_SINCE
 *
 * @param request The Gemini key request in flight, or '' when none.
 */
export function setGeminiRequest( request: GeminiRequest ) {
	return {
		type: actionTypes.SET_GEMINI_REQUEST,
		request,
	};
}

/**
 * @since PLUGIN_SINCE
 *
 * @param error Why the last background re-test of the saved key failed, or null.
 */
export function setGeminiVerifyError( error: GeminiError | null ) {
	return {
		type: actionTypes.SET_GEMINI_VERIFY_ERROR,
		error,
	};
}

/**
 * @since PLUGIN_SINCE
 *
 * @param attempted Whether the saved key was re-tested during this page load.
 */
export function setGeminiVerifyAttempted( attempted: boolean ) {
	return {
		type: actionTypes.SET_GEMINI_VERIFY_ATTEMPTED,
		attempted,
	};
}

/**
 * Save settings. The server merges the sections sent into the stored
 * settings, so send only the section you are changing.
 *
 * @param settings `{ tryaura_settings: { <section>: { ... } } }`
 */
export function* updateSettings( settings: any ) {
	yield setIsSaving( true );
	try {
		const result = yield {
			type: 'API_FETCH',
			path: '/tryaura/v1/settings',
			method: 'POST',
			data: settings,
		};
		yield setSettings( result );
		return result;
	} finally {
		yield setIsSaving( false );
	}
}

function toGeminiError( error: any ): GeminiError {
	return {
		reason: String( error?.data?.reason || error?.code || 'unknown' ),
		message: typeof error?.message === 'string' ? error.message : '',
	};
}

/**
 * Test a Gemini key and save it (with the model choices) if Google accepts it.
 * A key that fails the test is not saved.
 *
 * @since PLUGIN_SINCE
 *
 * @param args
 * @param args.apiKey     The key to test.
 * @param args.imageModel Image model to save with it.
 * @param args.videoModel Video model to save with it.
 */
export function* connectGemini( {
	apiKey,
	imageModel,
	videoModel,
}: {
	apiKey: string;
	imageModel?: string;
	videoModel?: string;
} ): Generator< any, GeminiResult, any > {
	yield setGeminiRequest( 'connect' );
	try {
		const result = yield {
			type: 'API_FETCH',
			path: '/tryaura/v1/settings/gemini/connect',
			method: 'POST',
			data: { apiKey, imageModel, videoModel },
		};
		yield setSettings( result );
		yield setGeminiVerifyError( null );
		return { success: true, settings: result };
	} catch ( error ) {
		return { success: false, error: toGeminiError( error ) };
	} finally {
		yield setGeminiRequest( '' );
	}
}

/**
 * Remove the saved Gemini key. Other settings are kept.
 *
 * @since PLUGIN_SINCE
 */
export function* disconnectGemini(): Generator< any, GeminiResult, any > {
	yield setGeminiRequest( 'disconnect' );
	try {
		const result = yield {
			type: 'API_FETCH',
			path: '/tryaura/v1/settings/gemini/disconnect',
			method: 'POST',
		};
		yield setSettings( result );
		yield setGeminiVerifyError( null );
		return { success: true, settings: result };
	} catch ( error ) {
		return { success: false, error: toGeminiError( error ) };
	} finally {
		yield setGeminiRequest( '' );
	}
}

/**
 * Re-test the saved Gemini key in the background and store the result.
 * Called once per page load when `gemini_connection.needsCheck` is true.
 *
 * @since PLUGIN_SINCE
 */
export function* verifyGeminiConnection(): Generator< any, GeminiResult, any > {
	yield setGeminiVerifyAttempted( true );
	yield setGeminiRequest( 'verify' );
	try {
		const result = yield {
			type: 'API_FETCH',
			path: '/tryaura/v1/settings/gemini/verify',
			method: 'POST',
		};
		yield setSettings( result );
		yield setGeminiVerifyError( null );
		return { success: true, settings: result };
	} catch ( error ) {
		const geminiError = toGeminiError( error );
		yield setGeminiVerifyError( geminiError );
		return { success: false, error: geminiError };
	} finally {
		yield setGeminiRequest( '' );
	}
}
