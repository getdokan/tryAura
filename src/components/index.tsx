import './style.scss';
import Button from './Button';
import Toggle from './Toggle';
import WpBtn from './WpBtn';
import ModernSelect from './ModernSelect';
import GroupButton from './GroupButton';
import DateRangePicker from './DateRangePicker';
import CrownIcon from './CrownIcon';
import Checkbox from './Checkbox';
import { GoogleGenAI } from '@google/genai';
import toast, { Toaster } from 'react-hot-toast';
import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import TryauraLogoWithText from './TryauraLogoWithText';

export { Button, WpBtn };
export { ModernSelect };
export { GroupButton };
export { DateRangePicker };
export { CrownIcon };
export { TryauraLogoWithText };
export { Checkbox };
export { GoogleGenAI };
export { toast };
export { Toggle };
export type { ButtonProps } from './Button';
export type { CheckboxProps } from './Checkbox';
export type { GroupButtonProps } from './GroupButton';

// Every bundle that includes this module carries its own copy of
// react-hot-toast, and a Toaster only renders toasts from its own copy.
// Mount one Toaster per copy, not one per page: otherwise a second bundle
// on the same page (the storefront try-on next to the shared components
// script that Pro's Live Try-On loads) never shows its toasts.
domReady( () => {
	const div = document.createElement( 'div' );
	div.className = 'aura-toaster';
	if ( ! document.getElementById( 'aura-toaster' ) ) {
		div.id = 'aura-toaster';
	}
	document.body.appendChild( div );
	createRoot( div ).render(
		<Toaster
			position="bottom-right"
			containerClassName="tryaura-toast-root"
		/>
	);
} );
