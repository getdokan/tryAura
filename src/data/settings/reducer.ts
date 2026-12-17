import * as actionTypes from './action-types';

const initialState = {
	settings: {},
	isFetching: false,
	isSaving: false,
	// Gemini key request in flight: '' | 'connect' | 'disconnect' | 'verify'.
	geminiRequest: '',
	// Why the last background re-test of the saved key failed (network, quota…).
	geminiVerifyError: null,
	// The saved key is re-tested at most once per page load.
	geminiVerifyAttempted: false,
};

const reducer = ( state = initialState, action: any ) => {
	switch ( action.type ) {
		case actionTypes.SET_SETTINGS:
			return {
				...state,
				settings: action.settings,
			};
		case actionTypes.SET_IS_FETCHING:
			return {
				...state,
				isFetching: action.isFetching,
			};
		case actionTypes.SET_IS_SAVING:
			return {
				...state,
				isSaving: action.isSaving,
			};
		case actionTypes.SET_GEMINI_REQUEST:
			return {
				...state,
				geminiRequest: action.request,
			};
		case actionTypes.SET_GEMINI_VERIFY_ERROR:
			return {
				...state,
				geminiVerifyError: action.error,
			};
		case actionTypes.SET_GEMINI_VERIFY_ATTEMPTED:
			return {
				...state,
				geminiVerifyAttempted: action.attempted,
			};
		default:
			return state;
	}
};

export default reducer;
