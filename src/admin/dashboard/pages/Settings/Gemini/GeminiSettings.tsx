import geminiLogo from '../assets/geminiLogo.svg';
import ApiKeyInput from '../components/ApiKeyInput';
import { ModernSelect, Button } from '../../../../../components';
import { toast } from '@tryaura/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigate } from 'react-router-dom';
import { useSelect, useDispatch } from '@wordpress/data';
import { Slot } from '@wordpress/components';
// @ts-ignore
import { STORE_NAME } from '@tryaura/settings';
import SettingDetailsContainer from '../components/SettingDetailsContainer';
import ConnectionBadge from './ConnectionBadge';
import useGeminiConnection, {
	isGeminiSettingsReadonly,
} from './useGeminiConnection';

const InitialLoader = () => {
	return (
		<div className="flex flex-col gap-[30px] w-full md:w-[550px] animate-pulse">
			<div className="flex flex-col gap-[24px]">
				<span className="block w-[63px] h-[62px] bg-gray-300 rounded-md"></span>
				<div>
					<span className="block h-[28px] w-[250px] bg-gray-300 rounded-md mb-[8px]"></span>
					<span className="block h-[18px] w-full bg-gray-300 rounded-md"></span>
				</div>
				<div>
					<span className="block h-[22px] w-[150px] bg-gray-300 rounded-md mb-[8px]"></span>
					<span className="block h-[40px] w-full bg-gray-300 rounded-md mb-[8px]"></span>
					<span className="block h-[15px] w-[250px] bg-gray-300 rounded-md"></span>
				</div>
			</div>
		</div>
	);
};

type FieldError = {
	message: string;
	// The tested key was a new one and was not saved.
	notSaved?: boolean;
};

const GeminiSettings = () => {
	const {
		videoModels,
		imageModels,
		defaultImageModel,
		defaultVideoModel,
		settings,
		saving,
	} = useSelect( ( select ) => {
		const models =
			select( 'tryaura/ai-models' ).getProviderModels( 'google' ) || {};

		const vModels: any[] = [];
		const iModels: any[] = [];

		Object.keys( models ).forEach( ( key ) => {
			const model = {
				label: models[ key ].label,
				value: key,
			};

			if ( models[ key ].identity === 'video' ) {
				vModels.push( model );
			} else if ( models[ key ].identity === 'image' ) {
				iModels.push( model );
			}
		} );

		return {
			videoModels: vModels,
			imageModels: iModels,
			defaultImageModel:
				select( 'tryaura/ai-models' ).getDefaultImageModel(),
			defaultVideoModel:
				select( 'tryaura/ai-models' ).getDefaultVideoModel(),
			settings: select( STORE_NAME ).getSettings(),
			saving: select( STORE_NAME ).isSavingSettings(),
		};
	}, [] );

	const { updateSettings, connectGemini, disconnectGemini } =
		useDispatch( STORE_NAME );
	// `fetching` stays true until the settings have loaded, so nothing can be
	// saved from an empty store.
	const { connection, display, request, verifyError, fetching } =
		useGeminiConnection();

	const navigate = useNavigate();
	const data = window.tryAura!;
	const readonly = isGeminiSettingsReadonly();

	// What is saved on the server.
	const savedGoogle = settings?.[ data.optionKey ]?.google || {};
	const savedKey: string = savedGoogle.apiKey || '';
	const savedImageModel: string = savedGoogle.imageModel || defaultImageModel;
	const savedVideoModel: string = savedGoogle.videoModel || defaultVideoModel;

	// What is on screen.
	const [ apiKey, setApiKey ] = useState< string >( '' );
	const [ selectedImageModel, setSelectedImageModel ] =
		useState< string >( '' );
	const [ selectedVideoModel, setSelectedVideoModel ] =
		useState< string >( '' );
	const [ fieldError, setFieldError ] = useState< FieldError | null >( null );

	// On mount or when the saved values change, update local state.
	useEffect( () => {
		setApiKey( savedKey );
		setSelectedImageModel( savedImageModel );
		setSelectedVideoModel( savedVideoModel );
	}, [ savedKey, savedImageModel, savedVideoModel ] );

	const trimmedKey = apiKey.trim();
	const keyChanged = trimmedKey !== savedKey;
	const modelsChanged =
		selectedImageModel !== savedImageModel ||
		selectedVideoModel !== savedVideoModel;
	const isConnected = !! savedKey && connection?.status === 'connected';
	const busy = !! request || saving;

	/*
	 * One main action, from the state on screen:
	 * - no key saved, or a different key typed: Connect (tests it first);
	 * - saved key unchanged, models changed: Save (models only);
	 * - saved key not connected: Connect (tests the saved key again);
	 * - connected, nothing changed: Disconnect.
	 */
	let mainAction: 'connect' | 'save' | 'disconnect' = 'disconnect';
	if ( ! savedKey || keyChanged ) {
		mainAction = 'connect';
	} else if ( modelsChanged ) {
		mainAction = 'save';
	} else if ( ! isConnected ) {
		mainAction = 'connect';
	}
	// A saved key can always be removed.
	const showSecondaryDisconnect = !! savedKey && mainAction !== 'disconnect';

	// Message under the field: the last action's error first, then what is
	// known about the saved key (only while the field still shows it).
	let message = '';
	if ( fieldError ) {
		message = fieldError.notSaved
			? `${ fieldError.message } ${ __(
					'The key was not saved.',
					'tryaura'
			  ) }`
			: fieldError.message;
	} else if ( savedKey && ! keyChanged && ! isConnected ) {
		if ( connection?.status === 'error' && connection?.message ) {
			message = connection.message;
		} else if ( verifyError?.message && request !== 'verify' ) {
			message = verifyError.message;
		}
	}

	const syncWindow = ( response: Record< string, any > ) => {
		const google = response?.[ data.optionKey ]?.google;
		if ( google ) {
			window.tryAura.apiKey = google.apiKey || '';
			window.tryAura.imageModel = google.imageModel || '';
			window.tryAura.videoModel = google.videoModel || '';
		}
	};

	const fallbackError = __( 'Something went wrong. Try again.', 'tryaura' );

	const onKeyChange = ( value: string ) => {
		setApiKey( value );
		setFieldError( null );
	};

	const onConnect = async () => {
		if ( ! trimmedKey ) {
			setFieldError( {
				message: __( 'Paste your Gemini key first.', 'tryaura' ),
			} );
			return;
		}

		setFieldError( null );

		const res = await connectGemini( {
			apiKey: trimmedKey,
			imageModel: selectedImageModel,
			videoModel: selectedVideoModel,
		} );

		if ( res.success ) {
			syncWindow( res.settings );
			toast.success(
				__( 'Gemini API settings saved successfully!', 'tryaura' )
			);
			return;
		}

		setFieldError( {
			message: res.error.message || fallbackError,
			notSaved: trimmedKey !== savedKey,
		} );
	};

	const onDisconnect = async () => {
		setFieldError( null );

		const res = await disconnectGemini();

		if ( res.success ) {
			syncWindow( res.settings );
			toast.success( __( 'Gemini disconnected.', 'tryaura' ) );
			return;
		}

		setFieldError( { message: res.error.message || fallbackError } );
	};

	const onSaveModels = async () => {
		try {
			// Send only the model choices; the server keeps everything else.
			const res = await updateSettings( {
				[ data.optionKey ]: {
					google: {
						imageModel: selectedImageModel,
						videoModel: selectedVideoModel,
					},
				},
			} );

			syncWindow( res );
			toast.success(
				__( 'Gemini API settings saved successfully!', 'tryaura' )
			);
		} catch ( e: unknown ) {
			const msg =
				e && typeof e === 'object' && 'message' in e
					? String( ( e as any ).message )
					: fallbackError;

			toast.error( msg );
		}
	};

	return (
		<SettingDetailsContainer
			footer={
				! fetching && (
					<>
						{ mainAction === 'connect' && (
							<Button
								className="py-3 px-7"
								onClick={ onConnect }
								disabled={ readonly || busy }
								loading={ request === 'connect' }
							>
								{ __( 'Connect', 'tryaura' ) }
							</Button>
						) }
						{ mainAction === 'save' && (
							<Button
								className="py-3 px-7"
								onClick={ onSaveModels }
								disabled={ readonly || busy }
								loading={ saving }
							>
								{ __( 'Save', 'tryaura' ) }
							</Button>
						) }
						{ ( mainAction === 'disconnect' ||
							showSecondaryDisconnect ) && (
							<Button
								className="py-3 px-7"
								variant={
									mainAction === 'disconnect'
										? 'solid'
										: 'outline'
								}
								onClick={ onDisconnect }
								disabled={ readonly || busy }
								loading={ request === 'disconnect' }
							>
								{ __( 'Disconnect', 'tryaura' ) }
							</Button>
						) }
						<Button
							className="py-3 px-7"
							variant="outline"
							onClick={ () => {
								navigate( '/settings' );
							} }
						>
							{ __( 'Cancel', 'tryaura' ) }
						</Button>
					</>
				)
			}
		>
			{ fetching ? (
				<InitialLoader />
			) : (
				<div className="flex flex-col w-full md:w-[550px]">
					<div className="flex flex-col gap-[24px] mb-[36px]">
						<div>
							<img src={ geminiLogo } alt="Gemini Logo" />
						</div>
						<div>
							<div className="flex flex-wrap items-center gap-x-[12px] gap-y-[4px] mb-[8px]">
								<div className="font-semibold text-[20px] leading-[28px] tracking-normal align-middle">
									{ __( 'Gemini Integration', 'tryaura' ) }
								</div>
								<ConnectionBadge display={ display } />
							</div>
							<div className="text-[14px] font-[400] leading-[18.67px] text-[rgba(99,99,99,1)]">
								{ __(
									'Connect your Gemini account with an API key. Need help finding your',
									'tryaura'
								) }
								&nbsp;
								<a
									href="https://aistudio.google.com/api-keys"
									className="text-primary underline hover:text-primary-dark"
									target="_blank"
									rel="noreferrer"
								>
									{ __( 'API key ?', 'tryaura' ) }
								</a>
							</div>
							{ readonly && (
								<div className="text-[14px] font-[400] leading-[18.67px] text-[rgba(99,99,99,1)] mt-[8px]">
									{ __(
										'These settings are read-only on this site.',
										'tryaura'
									) }
								</div>
							) }
						</div>
					</div>
					<div className="flex flex-col gap-[24px]">
						<ApiKeyInput
							apiKey={ apiKey }
							setApiKey={ onKeyChange }
							error={ message }
							readOnly={ readonly }
						/>
						{ apiKey && (
							<>
								<div>
									<ModernSelect
										value={ selectedImageModel }
										label={ __(
											'Select Image Model',
											'tryaura'
										) }
										onChange={ ( val ) => {
											setSelectedImageModel( val );
										} }
										options={ imageModels }
										variant="list"
										disabled={ readonly }
									/>
								</div>
								<Slot
									name="tryaura-choose-video-model"
									fillProps={ {
										ModernSelect,
										selectedVideoModel,
										setSelectedVideoModel,
										videoModels,
									} }
								/>
							</>
						) }
					</div>
				</div>
			) }
		</SettingDetailsContainer>
	);
};
export default GeminiSettings;
