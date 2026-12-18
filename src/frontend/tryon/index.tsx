import { createRoot } from '@wordpress/element';
import './style.scss';
import TryOnModal from './TryOnModal';
import GuestPrompt from './GuestPrompt';
import {
	WHITE,
	createTryOnEntry,
	getAccentColor,
	keepEntryClean,
} from './TryOnEntry';
import { addAction, applyFilters, doAction } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
// The bundled barrel, not `@tryaura/components`: that global library also
// carries the Gemini SDK, which the storefront must not load.
import { toast } from '../../components';

declare global {
	interface Window {
		// eslint-disable-line @typescript-eslint/consistent-type-definitions
		tryAura?: {
			restUrl?: string;
			nonce?: string;
			tryonNonce?: string;
			redirectNonce?: string;
			apiKey?: string;
			productId?: number;
			loginUrl?: string;
			registerUrl?: string;
			canRegister?: boolean | string;
			isLoggedIn?: boolean | string;
			hasPro?: boolean | string;
			wcExists?: boolean;
		};
	}
}

const AUTO_OPEN_PARAM = 'tryOnAutoOpen';
const GUEST_PROMPT_ROOT_ID = 'tryaura-guest-prompt-root';

let addToCartButton: HTMLElement | null = null;

// wp_localize_script() sends booleans as '1' and ''.
const isOn = ( value: unknown ): boolean =>
	true === value || '1' === value || 'true' === value || 1 === value;

// Login state comes from the page, so guests make no /wp/v2/users/me request.
const isUserLoggedIn = (): boolean =>
	isOn( window?.tryAura?.isLoggedIn ) ||
	document.body.classList.contains( 'logged-in' );

/**
 * Link to the login or account page that brings the shopper back to this
 * product with the try-on window open.
 *
 * @param baseUrl Login or account page URL.
 */
const getReturnLink = ( baseUrl?: string ): string => {
	const returnTo = new URL( window.location.href );
	returnTo.searchParams.set( AUTO_OPEN_PARAM, 'true' );
	returnTo.hash = '';

	const url = new URL( baseUrl || '/wp-login.php', window.location.href );
	url.searchParams.set( 'tryaura_redirect_to', returnTo.toString() );
	url.searchParams.set(
		'_tryaura_nonce',
		window?.tryAura?.redirectNonce ?? ''
	);

	return url.toString();
};

function openGuestPrompt( trigger: HTMLElement | null ) {
	if ( document.getElementById( GUEST_PROMPT_ROOT_ID ) ) {
		return;
	}

	const container = document.createElement( 'div' );
	container.id = GUEST_PROMPT_ROOT_ID;
	document.body.appendChild( container );

	const root: any = ( createRoot as any )( container );
	let closed = false;
	const handleClose = () => {
		if ( closed ) {
			return;
		}
		closed = true;
		try {
			root.unmount?.();
		} catch {}
		container.remove();
		trigger?.focus();
	};

	const settings = window?.tryAura ?? {};
	const registerUrl = isOn( settings.canRegister )
		? getReturnLink( settings.registerUrl || settings.loginUrl )
		: '';

	root.render(
		<GuestPrompt
			loginUrl={ getReturnLink( settings.loginUrl ) }
			registerUrl={ registerUrl }
			accentColor={
				addToCartButton ? getAccentColor( addToCartButton, WHITE ) : ''
			}
			onClose={ handleClose }
		/>
	);
}

async function getProductImageUrls(
	button: HTMLElement | null
): Promise< string[] > {
	button?.setAttribute( 'disabled', '' );
	const toastId = toast.loading( __( 'Loading try-on images..', 'tryaura' ) );

	try {
		const product: Record< number, string > = await apiFetch( {
			path: `/tryaura/v1/product/${ window?.tryAura?.productId }/images`,
		} );
		const images = product ? Object.values( product ) : [];

		if ( images.length ) {
			toast.success( __( 'Images loaded!', 'tryaura' ), { id: toastId } );
		} else {
			toast.error(
				__( 'No product images found to try on.', 'tryaura' ),
				{ id: toastId }
			);
		}
		return images;
	} catch ( e: any ) {
		// The page said logged in but the session is gone, e.g. a cached page.
		if ( 401 === e?.data?.status ) {
			toast.dismiss( toastId );
			openGuestPrompt( button );
			return [];
		}
		toast.error( __( 'No product images found to try on.', 'tryaura' ), {
			id: toastId,
		} );
		return [];
	} finally {
		button?.removeAttribute( 'disabled' );
	}
}

function openTryOnModal(
	productImages: string[],
	trigger: HTMLElement | null
) {
	const containerId = applyFilters(
		'tryaura.tryon.container_id',
		'tryaura-tryon-modal-root'
	);
	let container = document.getElementById( containerId );
	if ( ! container ) {
		container = document.createElement( 'div' );
		container.id = containerId;
		container.className = 'tryaura';
		document.body.appendChild( container );
	}
	const root: any = ( createRoot as any )( container );
	const handleClose = () => {
		try {
			root.unmount?.();
		} catch {}
		container?.remove();
		trigger?.focus();
	};
	root.render(
		<TryOnModal productImages={ productImages } onClose={ handleClose } />
	);
}

const handleTryOnBtnClick = async ( event: MouseEvent ) => {
	const button = event.currentTarget as HTMLElement;

	if ( ! isUserLoggedIn() ) {
		openGuestPrompt( button );
		return;
	}

	const images = await getProductImageUrls( button );
	if ( ! images.length ) {
		return;
	}
	openTryOnModal( images, button );
};

function injectButton() {
	const btnId = applyFilters(
		'tryaura.tryon.button_id',
		'tryaura-tryon-button'
	);
	const existing = document.getElementById( btnId );
	if ( existing ) {
		keepEntryClean( existing );
		return;
	}
	const addToCart: HTMLElement | null = document.querySelector(
		applyFilters(
			'tryaura.tryon.add_to_cart_selector',
			'.single_add_to_cart_button, .wc-block-add-to-cart-button, .wc-block-components-product-add-to-cart-button'
		)
	);
	if ( ! addToCart ) {
		return;
	}
	addToCartButton = addToCart;

	const btn = createTryOnEntry( addToCart, btnId );
	btn.addEventListener( 'click', handleTryOnBtnClick );

	doAction( 'tryaura.tryon.button_added', btn, addToCart );
}

addAction(
	'tryaura.tryon.button_added',
	'tryaura-tryon-button-added',
	async ( btn: HTMLElement ) => {
		// Back from login or a new account: open the try-on window.
		const currentUrl = new URL( window.location.href );
		if ( ! currentUrl.searchParams.get( AUTO_OPEN_PARAM ) ) {
			return;
		}
		currentUrl.searchParams.delete( AUTO_OPEN_PARAM );
		window.history.replaceState(
			window.history.state,
			'',
			currentUrl.toString()
		);

		// A guest only gets here from a shared link; wait for their click.
		if ( ! isUserLoggedIn() ) {
			return;
		}

		const productImages = await getProductImageUrls( btn );
		if ( productImages.length ) {
			openTryOnModal( productImages, btn );
		}
	}
);

function init() {
	injectButton();
	const observer = new MutationObserver( () => injectButton() );
	observer.observe( document.body, { childList: true, subtree: true } );
}

document.addEventListener( 'DOMContentLoaded', init );
