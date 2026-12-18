import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Camera } from 'lucide-react';
import type { CSSProperties } from 'react';
import './style.scss';

type GuestPromptProps = {
	/** Login page link that returns to this product with try-on open. */
	loginUrl: string;
	/** Account page link for a new account, empty when the store has none. */
	registerUrl?: string;
	/** Theme's main colour for the buttons, empty for the default. */
	accentColor?: string;
	onClose: () => void;
};

const DIALOG_ID = 'tryaura-guest-prompt';
const TITLE_ID = 'tryaura-guest-prompt-title';
const TEXT_ID = 'tryaura-guest-prompt-text';

/**
 * Tells a guest that try-on needs an account, and why, before sending them to
 * log in.
 *
 * A native modal <dialog>: the browser keeps focus inside it and marks it as a
 * modal dialog. Escape, Not now and a click on the backdrop close it.
 *
 * @param props Component props.
 */
const GuestPrompt = ( props: GuestPromptProps ) => {
	const { loginUrl, registerUrl, accentColor, onClose } = props;
	const dialogRef = useRef< HTMLDialogElement >( null );
	const loginRef = useRef< HTMLAnchorElement >( null );

	useEffect( () => {
		const dialog = dialogRef.current;
		if ( ! dialog ) {
			return undefined;
		}

		if ( typeof dialog.showModal === 'function' ) {
			if ( ! dialog.open ) {
				dialog.showModal();
			}
		} else {
			dialog.setAttribute( 'open', '' );
		}
		loginRef.current?.focus();

		// Escape. Close through React so the prompt unmounts.
		const onCancel = ( event: Event ) => {
			event.preventDefault();
			onClose();
		};
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				event.preventDefault();
				onClose();
			}
		};
		// The panel fills the dialog, so only a backdrop click targets the dialog itself.
		const onClick = ( event: MouseEvent ) => {
			if ( event.target === dialog ) {
				onClose();
			}
		};

		dialog.addEventListener( 'cancel', onCancel );
		dialog.addEventListener( 'keydown', onKeyDown );
		dialog.addEventListener( 'click', onClick );

		return () => {
			dialog.removeEventListener( 'cancel', onCancel );
			dialog.removeEventListener( 'keydown', onKeyDown );
			dialog.removeEventListener( 'click', onClick );
		};
	}, [ onClose ] );

	const style = accentColor
		? ( { '--tryaura-accent': accentColor } as CSSProperties )
		: undefined;

	return (
		<dialog
			ref={ dialogRef }
			id={ DIALOG_ID }
			className="tryaura-guest-prompt"
			aria-labelledby={ TITLE_ID }
			aria-describedby={ TEXT_ID }
			style={ style }
		>
			<div className="tryaura-guest-prompt-panel">
				<span className="tryaura-guest-prompt-icon" aria-hidden="true">
					<Camera size={ 24 } />
				</span>
				<h2 id={ TITLE_ID } className="tryaura-guest-prompt-title">
					{ __( 'Log in to try this on', 'tryaura' ) }
				</h2>
				<p id={ TEXT_ID } className="tryaura-guest-prompt-text">
					{ __(
						'Try-on uses your photo, so we ask you to log in first. It takes a few seconds, and we bring you straight back here.',
						'tryaura'
					) }
				</p>
				<div className="tryaura-guest-prompt-actions">
					<a
						ref={ loginRef }
						href={ loginUrl }
						className="tryaura-guest-prompt-action tryaura-guest-prompt-action-primary"
					>
						{ __( 'Log in', 'tryaura' ) }
					</a>
					{ registerUrl && (
						<a
							href={ registerUrl }
							className="tryaura-guest-prompt-action tryaura-guest-prompt-action-secondary"
						>
							{ __( 'Create account', 'tryaura' ) }
						</a>
					) }
					<button
						type="button"
						className="tryaura-guest-prompt-action tryaura-guest-prompt-action-tertiary"
						onClick={ onClose }
					>
						{ __( 'Not now', 'tryaura' ) }
					</button>
				</div>
			</div>
		</dialog>
	);
};

export default GuestPrompt;
