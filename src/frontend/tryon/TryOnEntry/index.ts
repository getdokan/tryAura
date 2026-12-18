import { __ } from '@wordpress/i18n';
import './style.scss';

export const ENTRY_ID = 'tryaura-tryon-entry';
const HINT_ID = 'tryaura-tryon-hint';

// Lucide "camera", inline so the entry needs no React.
const CAMERA_ICON =
	'<svg class="tryaura-tryon-button-icon"xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>';

// Add to cart classes that carry its state or behaviour, not the theme's button look.
const SKIP_CLASS =
	/add[_-]to[_-]cart|^alt$|^disabled$|^loading$|^added$|^wc-variation-/;

type Rgba = [ number, number, number, number ];

export const WHITE: Rgba = [ 255, 255, 255, 1 ];

const parseColor = ( value: string ): Rgba | null => {
	const match = value.match(
		/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,/]+([\d.]+)(%?))?\s*\)$/
	);
	if ( ! match ) {
		return null;
	}
	let alpha = match[ 4 ] === undefined ? 1 : parseFloat( match[ 4 ] );
	if ( match[ 5 ] ) {
		alpha /= 100;
	}
	return [
		parseFloat( match[ 1 ] ),
		parseFloat( match[ 2 ] ),
		parseFloat( match[ 3 ] ),
		alpha,
	];
};

const luminance = ( [ r, g, b ]: Rgba ): number => {
	const channel = ( value: number ) => {
		const c = value / 255;
		return c <= 0.03928
			? c / 12.92
			: Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
	};
	return (
		0.2126 * channel( r ) + 0.7152 * channel( g ) + 0.0722 * channel( b )
	);
};

const contrast = ( a: Rgba, b: Rgba ): number => {
	const [ light, dark ] = [ luminance( a ), luminance( b ) ].sort(
		( x, y ) => y - x
	);
	return ( light + 0.05 ) / ( dark + 0.05 );
};

/**
 * The first solid background behind an element, white if none is set.
 *
 * @param element Element to start from.
 */
export const getBackdrop = ( element: HTMLElement ): Rgba => {
	for ( let node = element.parentElement; node; node = node.parentElement ) {
		const color = parseColor(
			window.getComputedStyle( node ).backgroundColor
		);
		if ( color && color[ 3 ] >= 0.5 ) {
			return color;
		}
	}
	return WHITE;
};

/**
 * The theme's main colour, taken from Add to cart: its background, else its
 * text colour. Empty when neither reads at 4.5:1 on the backdrop, so the
 * stylesheet falls back to the surrounding text colour.
 *
 * @param addToCart The Add to cart button.
 * @param backdrop  Colour the accent is drawn on.
 */
export const getAccentColor = (
	addToCart: HTMLElement,
	backdrop: Rgba
): string => {
	const style = window.getComputedStyle( addToCart );
	for ( const value of [ style.backgroundColor, style.color ] ) {
		const color = parseColor( value );
		if (
			color &&
			color[ 3 ] >= 0.99 &&
			contrast( color, backdrop ) >= 4.5
		) {
			return value;
		}
	}
	return '';
};

/**
 * Keep the theme's button classes (size, font, shape) without Add to cart's
 * own colours, state or behaviour.
 *
 * @param addToCart The Add to cart button.
 */
const getButtonClassName = ( addToCart: HTMLElement ): string => {
	const classes = Array.from( addToCart.classList ).filter(
		( name ) => ! SKIP_CLASS.test( name )
	);
	if ( ! classes.length ) {
		classes.push( 'button' );
	}
	classes.push( 'tryaura-tryon-button' );
	return classes.join( ' ' );
};

/**
 * Let a one-row flex container wrap, so the entry can drop under Add to cart
 * on a narrow screen instead of squeezing it.
 *
 * @param parent The container Add to cart sits in.
 */
const allowWrap = ( parent: HTMLElement | null ) => {
	if ( ! parent ) {
		return;
	}
	const style = window.getComputedStyle( parent );
	if (
		style.display.includes( 'flex' ) &&
		style.flexDirection.startsWith( 'row' ) &&
		'nowrap' === style.flexWrap
	) {
		parent.style.flexWrap = 'wrap';
	}
};

/**
 * Add the "Try it on" button, with its line underneath, after Add to cart.
 *
 * @param addToCart The Add to cart button.
 * @param buttonId  Id for the button.
 */
export const createTryOnEntry = (
	addToCart: HTMLElement,
	buttonId: string
): HTMLButtonElement => {
	const entry = document.createElement( 'div' );
	entry.id = ENTRY_ID;
	entry.className = 'tryaura-tryon-entry';

	const button = document.createElement( 'button' );
	button.id = buttonId;
	button.type = 'button';
	button.className = getButtonClassName( addToCart );
	button.setAttribute( 'aria-haspopup', 'dialog' );
	button.setAttribute( 'aria-describedby', HINT_ID );
	button.innerHTML = CAMERA_ICON;

	const label = document.createElement( 'span' );
	label.className = 'tryaura-tryon-button-label';
	label.textContent = __( 'Try it on', 'tryaura' );
	button.appendChild( label );

	const hint = document.createElement( 'p' );
	hint.id = HINT_ID;
	hint.className = 'tryaura-tryon-entry-hint';
	hint.textContent = __( 'See it on you in a few seconds', 'tryaura' );

	entry.append( button, hint );

	const accent = getAccentColor( addToCart, getBackdrop( addToCart ) );
	if ( accent ) {
		entry.style.setProperty( '--tryaura-accent', accent );
	}

	addToCart.insertAdjacentElement( 'afterend', entry );
	allowWrap( entry.parentElement );

	return button;
};

/**
 * Move anything other plugins insert inside the entry to just after it.
 *
 * TryAura Pro puts its Live try-on button right after `#tryaura-tryon-button`,
 * which would land between the button and its line.
 *
 * @param button The Try it on button.
 */
export const keepEntryClean = ( button: HTMLElement ) => {
	const entry = button.parentElement;
	if ( ! entry || entry.id !== ENTRY_ID ) {
		return;
	}
	let anchor: Element = entry;
	Array.from( entry.children ).forEach( ( child ) => {
		if ( child === button || child.id === HINT_ID ) {
			return;
		}
		anchor.insertAdjacentElement( 'afterend', child );
		anchor = child;
	} );
};
