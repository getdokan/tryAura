import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { X } from 'lucide-react';
import UserImageSection from './UserImageSection';
import ProductImagesSection from './ProductImagesSection';
import Output from './Output';
import { applyFilters, doAction } from '@wordpress/hooks';
import { Button } from '../../components';
import {
	getMaxPhotoMb,
	isAcceptedPhotoSize,
	isAcceptedPhotoType,
	preparePhotoForUpload,
} from './UserImageSection/photo';

type TryOnModalProps = {
	productImages: string[];
	onClose: () => void;
};

const TITLE_ID = 'tryaura-tryon-modal-title';
const HINT_ID = 'tryaura-tryon-modal-hint';

const FOCUSABLE_SELECTOR = [
	'a[href]',
	'button:not([disabled])',
	'input:not([disabled]):not([type="hidden"])',
	'select:not([disabled])',
	'textarea:not([disabled])',
	'[tabindex]:not([tabindex="-1"])',
].join( ',' );

const TryOnModal = ( { productImages, onClose }: TryOnModalProps ) => {
	const [ userImages, setUserImages ] = useState< string[] >( [] );
	const [ status, setStatus ] = useState<
		'idle' | 'fetching' | 'generating' | 'parsing' | 'done' | 'error'
	>( 'idle' );
	const [ error, setError ] = useState< string | null >( null );
	const [ generatedUrl, setGeneratedUrl ] = useState< string | null >( null );
	const [ activeTab, setActiveTab ] = useState< 'upload' | 'camera' >(
		'upload'
	);
	const [ cameraActive, setCameraActive ] = useState< boolean >( false );
	const [ selectedProductImages, setSelectedProductImages ] = useState<
		string[]
	>( productImages.length > 0 ? [ productImages[ 0 ] ] : [] );

	// Camera
	const videoRef = useRef< HTMLVideoElement | null >( null );
	const streamRef = useRef< MediaStream | null >( null );
	const canvasRef = useRef< HTMLCanvasElement | null >( null );

	// Dialog
	const dialogRef = useRef< HTMLDivElement | null >( null );
	const bodyRef = useRef< HTMLDivElement | null >( null );
	const outputRef = useRef< HTMLDivElement | null >( null );
	const pointerDownOnOverlay = useRef( false );
	const abortRef = useRef< AbortController | null >( null );

	const isBusy =
		status === 'fetching' ||
		status === 'generating' ||
		status === 'parsing';

	// Read by the document listeners, which are registered once.
	const isBusyRef = useRef( isBusy );
	isBusyRef.current = isBusy;
	const onCloseRef = useRef( onClose );
	onCloseRef.current = onClose;

	// A new or removed photo starts over after a failed try.
	const clearErrorStatus = () =>
		setStatus( ( current ) => ( current === 'error' ? 'idle' : current ) );

	useEffect( () => {
		const ownerDocument = dialogRef.current?.ownerDocument ?? document;
		const previouslyFocused =
			ownerDocument.activeElement as HTMLElement | null;

		document.body.classList.add( 'tryaura-tryon-open' );
		dialogRef.current?.focus();

		const onKeyDown = ( event: KeyboardEvent ) => {
			const dialog = dialogRef.current;
			if ( ! dialog ) {
				return;
			}

			if ( event.key === 'Escape' ) {
				// Keep the window open while a try-on is being created.
				if ( ! isBusyRef.current ) {
					event.preventDefault();
					onCloseRef.current();
				}
				return;
			}

			if ( event.key !== 'Tab' ) {
				return;
			}

			// Keep keyboard focus inside the dialog.
			const focusable = Array.from(
				dialog.querySelectorAll< HTMLElement >( FOCUSABLE_SELECTOR )
			).filter( ( el ) => el.getClientRects().length > 0 );

			if ( ! focusable.length ) {
				event.preventDefault();
				dialog.focus();
				return;
			}

			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];
			const active = dialog.ownerDocument.activeElement;

			if ( ! dialog.contains( active ) ) {
				event.preventDefault();
				first.focus();
			} else if (
				event.shiftKey &&
				( active === first || active === dialog )
			) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && active === last ) {
				event.preventDefault();
				first.focus();
			}
		};

		document.addEventListener( 'keydown', onKeyDown );

		return () => {
			document.removeEventListener( 'keydown', onKeyDown );
			document.body.classList.remove( 'tryaura-tryon-open' );
			abortRef.current?.abort();
			abortRef.current = null;
			stopCamera();

			// Return focus to what opened the window. The Try on button is
			// disabled while images load, so focus is often on <body> by now.
			const buttonId = applyFilters(
				'tryaura.tryon.button_id',
				'tryaura-tryon-button'
			) as string;
			const target =
				previouslyFocused &&
				previouslyFocused !== document.body &&
				previouslyFocused.isConnected
					? previouslyFocused
					: document.getElementById( buttonId );

			target?.focus?.();
		};
	}, [] );

	// While creating, and when the result is ready, bring the result area to
	// the top of the scroll area. On phones Output also moves above the photo
	// (order-first), so "Creating your preview…", Cancel and the result are in
	// view without scrolling.
	useEffect( () => {
		// 'fetching' is the first busy step of every run.
		if ( status !== 'fetching' && status !== 'done' ) {
			return;
		}
		const body = bodyRef.current;
		const output = outputRef.current;
		if ( ! body || ! output ) {
			return;
		}
		const reduceMotion = window.matchMedia?.(
			'(prefers-reduced-motion: reduce)'
		)?.matches;
		body.scrollTo( {
			top: Math.max( 0, output.offsetTop - 16 ),
			behavior: reduceMotion ? 'auto' : 'smooth',
		} );
	}, [ status ] );

	const startCamera = async () => {
		try {
			doAction( 'tryaura.before_camera_start', {
				videoRef,
				streamRef,
				canvasRef,
			} );
			const stream = await navigator.mediaDevices.getUserMedia( {
				video: { facingMode: 'user' },
				audio: false,
			} );
			streamRef.current = stream;
			setCameraActive( true );
			const video = videoRef.current;
			if ( video ) {
				try {
					( video as any ).srcObject = stream;
					await video.play?.();
				} catch {}
			}
			setError( null );

			doAction( 'tryaura.after_camera_start', {
				videoRef,
				streamRef,
				canvasRef,
			} );
		} catch ( e: any ) {
			setError(
				e?.message || __( 'Unable to access camera.', 'tryaura' )
			);
		}
	};

	const stopCamera = () => {
		try {
			streamRef.current?.getTracks().forEach( ( t ) => t.stop() );
		} catch {}
		streamRef.current = null;
		setCameraActive( false );
		doAction( 'tryaura.after_camera_stop', videoRef, streamRef, canvasRef );
		const video = videoRef.current;
		if ( video ) {
			try {
				video.pause?.();
				( video as any ).srcObject = null;
				video.load?.();
			} catch {}
		}
	};

	// Stop camera when switching away from Camera tab
	useEffect( () => {
		if ( activeTab !== 'camera' ) {
			stopCamera();
		}
	}, [ activeTab ] );

	// Attach stream to video when camera becomes active or when returning to Camera tab
	useEffect( () => {
		const video = videoRef.current;
		const stream = streamRef.current;
		if ( cameraActive && activeTab === 'camera' && video && stream ) {
			try {
				( video as any ).srcObject = stream;
				video.play?.().catch( () => {} );
			} catch {}
		}
	}, [ cameraActive, activeTab ] );

	const capture = () => {
		if ( ! videoRef.current ) {
			return;
		}
		const video = videoRef.current;
		// Ensure video has enough data and valid dimensions
		if (
			( video as any ).readyState !== undefined &&
			( video as any ).readyState < 2
		) {
			setError(
				__(
					'Camera not ready yet. Please wait a moment and try again.',
					'tryaura'
				)
			);
			return;
		}
		const w = applyFilters(
			'tryaura.tryon.photo_capture_width',
			video.videoWidth || 640
		);
		const h = applyFilters(
			'tryaura.tryon.photo_capture_height',
			video.videoHeight || 480
		);
		if ( ! w || ! h ) {
			setError(
				__(
					'Camera not ready yet. Please wait a moment and try again.',
					'tryaura'
				)
			);
			return;
		}
		doAction( 'tryaura.before_photo_capture', { videoRef, canvasRef } );
		if ( ! canvasRef.current ) {
			canvasRef.current = document.createElement( 'canvas' );
		}
		const canvas = canvasRef.current;
		canvas.width = w;
		canvas.height = h;
		const ctx = canvas.getContext( '2d' );
		if ( ! ctx ) {
			return;
		}
		ctx.drawImage( video, 0, 0, w, h );
		const dataUrl = applyFilters(
			'tryaura.tryon.photo_capture_data_url',
			canvas.toDataURL( 'image/jpeg', 0.95 )
		);
		setUserImages( [ dataUrl ] );
		setError( null );
		clearErrorStatus();
		stopCamera();

		doAction( 'tryaura.after_photo_capture', {
			videoRef,
			canvasRef,
			dataUrl,
		} );
	};

	const onFileChange = ( e: any ) => {
		const files: FileList | undefined = e?.target?.files;

		if ( ! files || files.length === 0 ) {
			return;
		}

		// Reset the input so choosing the same file again fires a change.
		const resetInput = () => {
			try {
				if ( e?.target ) {
					e.target.value = null;
				}
			} catch {}
		};

		for ( let i = 0; i < files.length; i++ ) {
			if ( ! isAcceptedPhotoType( files[ i ] ) ) {
				setError(
					__( 'Please choose a JPG or PNG photo.', 'tryaura' )
				);
				resetInput();
				return;
			}
			if ( ! isAcceptedPhotoSize( files[ i ] ) ) {
				setError(
					sprintf(
						/* translators: %s: largest photo size accepted, in MB. */
						__(
							'This photo is too large. Please choose one up to %s MB.',
							'tryaura'
						),
						getMaxPhotoMb()
					)
				);
				resetInput();
				return;
			}
		}

		const readers: Promise< string >[] = [];
		for ( let i = 0; i < files.length; i++ ) {
			const f = files[ i ];
			readers.push(
				new Promise( ( resolve, reject ) => {
					const reader = new FileReader();
					reader.onloadend = () => resolve( reader.result as string );
					reader.onerror = reject;
					reader.readAsDataURL( f );
				} )
			);
		}
		Promise.all( readers )
			.then( ( results ) => {
				doAction( 'tryaura.photo_selected_before', {
					files,
					results,
				} );
				setUserImages( results );
				setError( null );
				clearErrorStatus();
				doAction( 'tryaura.photo_selected_after', { files, results } );
			} )
			.catch( () => {
				setError(
					__( 'Failed to read one or more files.', 'tryaura' )
				);
			} );
		resetInput();
	};

	const removeUserImage = ( index: number ) => {
		setUserImages( ( prev ) => prev.filter( ( _, i ) => i !== index ) );
		clearErrorStatus();
	};

	const toggleProductImage = ( url: string ) => {
		url = applyFilters( 'tryaura.tryon.product_image_url', url );
		setSelectedProductImages( ( prev ) => {
			if ( prev.includes( url ) ) {
				if ( prev.length <= 1 ) {
					return prev;
				}
				return prev.filter( ( u ) => u !== url );
			}
			if ( prev.length < 3 ) {
				return [ ...prev, url ];
			}
			return prev;
		} );
	};

	const toInlineData = async (
		img: string,
		signal?: AbortSignal
	): Promise< { mimeType: string; data: string } > => {
		if ( img.startsWith( 'data:' ) ) {
			const comma = img.indexOf( ',' );
			const header = img.substring( 0, Math.max( 0, comma ) );
			const match = /^data:([^;]+)/.exec( header );
			const mimeType = match && match[ 1 ] ? match[ 1 ] : 'image/png';
			const data = comma >= 0 ? img.substring( comma + 1 ) : img;
			return { mimeType, data };
		}
		const resp = ( await apiFetch( {
			url: img,
			parse: false,
			signal,
		} ) ) as Response;
		const blob = await resp.blob();
		const mimeType = blob.type || 'image/png';
		const base64 = await new Promise< string >( ( resolve, reject ) => {
			const reader = new FileReader();
			reader.onloadend = () => {
				const result = reader.result as string;
				const comma = result.indexOf( ',' );
				resolve( comma >= 0 ? result.substring( comma + 1 ) : result );
			};
			reader.onerror = reject;
			reader.readAsDataURL( blob );
		} );
		return { mimeType, data: base64 };
	};

	const doTry = async () => {
		if ( userImages.length === 0 ) {
			setError(
				__( 'Please select or capture your photo first.', 'tryaura' )
			);
			return;
		}
		if ( selectedProductImages.length === 0 ) {
			setError(
				__( 'Please select at least one product image.', 'tryaura' )
			);
			return;
		}

		// One request at a time; Cancel aborts it through this controller.
		abortRef.current?.abort();
		const controller = new AbortController();
		abortRef.current = controller;
		const { signal } = controller;
		const isCurrentRun = () =>
			abortRef.current === controller && ! signal.aborted;

		try {
			setError( null );
			setStatus( 'fetching' );

			// Downscale and re-encode before sending, so the request stays small.
			const primaryUserImage = await preparePhotoForUpload(
				userImages[ 0 ]
			);
			if ( ! isCurrentRun() ) {
				return;
			}
			const userInline = await toInlineData( primaryUserImage, signal );
			const productInlineList = await Promise.all(
				selectedProductImages.map( ( img ) =>
					toInlineData( img, signal )
				)
			);
			if ( ! isCurrentRun() ) {
				return;
			}

			const images = [
				`data:${ userInline.mimeType };base64,${ userInline.data }`,
				...productInlineList.map(
					( p ) => `data:${ p.mimeType };base64,${ p.data }`
				),
			];

			setStatus( 'generating' );

			const promptText = applyFilters(
				'tryaura.tryon.prompt_text',
				'Create a realistic virtual try-on image. The first image is the model/user/customer photo. The subsequent image(s) are the product to wear/use. Put the product on the person naturally with correct proportions, lighting, and perspective. Keep a neutral background suitable for eCommerce. Do not change the model/user/customer face appearance'
			);

			// @ts-ignore
			const restUrl = window?.tryAura?.restUrl;
			// @ts-ignore
			const nonce = window?.tryAura?.tryonNonce;

			if ( ! restUrl || ! nonce ) {
				throw new Error(
					__( 'REST API not configured properly.', 'tryaura' )
				);
			}

			// @ts-ignore
			const productId = window?.tryAura?.productId;

			const data = ( await apiFetch( {
				url: `${ restUrl.replace( /\/?$/, '/' ) }generate/v1/image`,
				method: 'POST',
				headers: {
					'X-WP-Nonce': nonce,
				},
				data: {
					prompt: promptText,
					images,
					object_id: productId,
					object_type: 'product',
					generated_from: 'tryon',
					tryonNonce: nonce,
				},
				signal,
			} ) ) as any;

			if ( ! isCurrentRun() ) {
				return;
			}

			if ( data.image ) {
				const dataUrl = `data:image/png;base64,${ data.image }`;
				setGeneratedUrl( dataUrl );
				setStatus( 'done' );
			} else {
				throw new Error(
					__( 'Model did not return an image.', 'tryaura' )
				);
			}
		} catch ( e: any ) {
			// Cancelled: cancelTry() has already reset the window.
			if ( signal.aborted || abortRef.current !== controller ) {
				return;
			}
			setError( e?.message || __( 'Generation failed.', 'tryaura' ) );
			setStatus( 'error' );
		} finally {
			if ( abortRef.current === controller ) {
				abortRef.current = null;
			}
		}
	};

	const cancelTry = () => {
		const controller = abortRef.current;
		abortRef.current = null;
		controller?.abort();
		setError( null );
		setStatus( 'idle' );
	};

	const addToCart = () => {
		// @ts-ignore
		const productId = applyFilters(
			'tryaura.tryon.product_id',
			window?.tryAura?.productId
		);
		if ( productId ) {
			window.location.href = applyFilters(
				'tryaura.tryon.add_to_cart_url',
				`?add-to-cart=${ productId }`
			);
		}
	};

	const needsPhoto = userImages.length === 0;
	const tryDisabled =
		isBusy || needsPhoto || selectedProductImages.length === 0;

	// Text in the result area before a preview exists.
	let message = __( 'Add your photo, then select Try it on.', 'tryaura' );
	if ( status === 'error' ) {
		message = __( 'Something went wrong. Please try again.', 'tryaura' );
	} else if ( cameraActive ) {
		message = __( 'Camera on. Select Capture when ready.', 'tryaura' );
	} else if ( ! needsPhoto ) {
		message = __(
			'Photo added. Select Try it on to see your preview.',
			'tryaura'
		);
	}

	return (
		<>
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions, jsx-a11y/click-events-have-key-events -- Backdrop click; Escape is handled on the document. */ }
			<div
				className="ai-enhancer-modal tryaura-tryon-dialog fixed inset-0 bg-[rgba(0,0,0,0.5)] flex items-center justify-center p-3 sm:p-6 z-200000"
				onMouseDown={ ( event ) => {
					pointerDownOnOverlay.current =
						event.target === event.currentTarget;
				} }
				onClick={ ( event ) => {
					const startedOnOverlay = pointerDownOnOverlay.current;
					pointerDownOnOverlay.current = false;
					if (
						startedOnOverlay &&
						event.target === event.currentTarget &&
						! isBusy
					) {
						onClose();
					}
				} }
			>
				<div
					ref={ dialogRef }
					role="dialog"
					aria-modal="true"
					aria-labelledby={ TITLE_ID }
					tabIndex={ -1 }
					className="ai-enhancer-modal__content flex flex-col bg-white rounded-[3px] w-full max-w-250 sm:w-[90vw] max-h-full sm:max-h-[90vh] overflow-hidden shadow-xl outline-none"
				>
					<div className="shrink-0 flex flex-row items-center justify-between gap-3 border-b border-solid border-b-[#E9E9E9] p-[10px_12px_10px_16px] sm:p-[12px_16px_12px_24px]">
						<h2
							id={ TITLE_ID }
							className="m-0 p-0 font-bold text-[18px] leading-[26px] text-[#25252D]"
						>
							{ __( 'Try it on', 'tryaura' ) }
						</h2>
						<button
							type="button"
							className="inline-flex shrink-0 items-center justify-center w-10 h-10 m-0 p-0 rounded-full border border-solid border-[#E4E4E7] bg-[#F4F4F5] text-[#25252D] cursor-pointer hover:bg-[#E4E4E7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25252D] disabled:cursor-not-allowed disabled:opacity-50"
							onClick={ onClose }
							aria-label={ __( 'Close', 'tryaura' ) }
							disabled={ isBusy }
						>
							<X size={ 20 } aria-hidden="true" />
						</button>
					</div>

					<div
						ref={ bodyRef }
						className="relative flex-1 min-h-0 overflow-y-auto overscroll-contain"
					>
						<div className="flex flex-col sm:flex-row gap-6 p-4 sm:p-6">
							<UserImageSection
								onFileChange={ onFileChange }
								userImages={ userImages }
								removeUserImage={ removeUserImage }
								videoRef={ videoRef }
								capture={ capture }
								cameraActive={ cameraActive }
								setActiveTab={ setActiveTab }
								startCamera={ startCamera }
								stopCamera={ stopCamera }
								activeTab={ activeTab }
								setUserImages={ setUserImages }
								error={ error }
								isBusy={ isBusy }
							/>

							<ProductImagesSection
								productImages={ productImages }
								selectedProductImages={ selectedProductImages }
								onToggleImage={ toggleProductImage }
								isBusy={ isBusy }
							/>

							<Output
								ref={ outputRef }
								generatedUrl={ generatedUrl }
								message={ message }
								isBusy={ isBusy }
								status={ status }
								onCancel={ cancelTry }
							/>
						</div>
					</div>

					{ /* Actions: stay at the bottom of the window at every width. */ }
					<div className="shrink-0 flex flex-col sm:flex-row sm:items-center sm:justify-end gap-2 sm:gap-4 border-t border-solid border-t-[#E9E9E9] bg-white p-[12px_16px] sm:p-[16px_24px]">
						{ needsPhoto && ! isBusy ? (
							<p
								id={ HINT_ID }
								className="m-0 text-[13px] leading-[18px] text-[#5C5C66] text-center sm:text-right"
							>
								{ __(
									'Add your photo to continue',
									'tryaura'
								) }
							</p>
						) : null }
						<div className="flex flex-row gap-3 w-full sm:w-auto">
							<Button
								className="flex-1 sm:flex-none min-h-11 px-5 bg-black text-white enabled:hover:bg-black/90 disabled:opacity-100 disabled:bg-[#F1F1F4] disabled:text-[#5C5C66]"
								onClick={ doTry }
								disabled={ tryDisabled }
								aria-describedby={
									needsPhoto && ! isBusy ? HINT_ID : undefined
								}
								loading={ isBusy }
							>
								{ isBusy
									? __( 'Trying it on…', 'tryaura' )
									: __( 'Try it on', 'tryaura' ) }
							</Button>
							<Button
								className="flex-1 sm:flex-none min-h-11 px-5"
								onClick={ addToCart }
								variant="outline"
								disabled={ isBusy }
							>
								{ __( 'Add to cart', 'tryaura' ) }
							</Button>
						</div>
					</div>
				</div>
			</div>
		</>
	);
};

export default TryOnModal;
