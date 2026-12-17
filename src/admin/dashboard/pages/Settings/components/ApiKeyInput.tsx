import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { twMerge } from 'tailwind-merge';

const INPUT_ID = 'gemini-api-key';
const MESSAGE_ID = 'gemini-api-key-message';

export default function ApiKeyInput( {
	apiKey,
	setApiKey,
	error = '',
	readOnly = false,
}: {
	apiKey: string;
	setApiKey: ( value: string ) => void;
	// Message shown under the field (empty key, failed key test…).
	error?: string;
	readOnly?: boolean;
} ) {
	const [ isHidden, setIsHidden ] = useState( true );
	const hasError = !! error;

	return (
		<div className="flex flex-col w-full">
			{ /* Label */ }
			<label
				className="text-[14px] font-[500] text-[rgba(37, 37, 45, 1)] mb-[7px]"
				htmlFor={ INPUT_ID }
			>
				{ __( 'Gemini API key', 'tryaura' ) }
			</label>

			{ /* Input + Toggle */ }
			<div className="relative mb-[8px]">
				<input
					type={ isHidden ? 'password' : 'text' }
					value={ apiKey }
					onChange={ ( e ) => setApiKey( e.target.value ) }
					placeholder={ __( 'Enter your API key', 'tryaura' ) }
					className={ twMerge(
						'w-full pr-16 border border-[#E9E9E9] rounded-[5px] px-3 py-1',
						hasError && 'border-red-600',
						readOnly && 'bg-neutral-50 cursor-not-allowed'
					) }
					id={ INPUT_ID }
					readOnly={ readOnly }
					aria-invalid={ hasError }
					aria-describedby={ MESSAGE_ID }
					autoComplete="off"
					spellCheck={ false }
				/>

				{ /* Show/Hide button */ }
				<button
					type="button"
					onClick={ () => setIsHidden( ! isHidden ) }
					className="absolute inset-y-0 right-0 px-3 py-2 text-sm font-medium"
				>
					{ isHidden
						? __( 'Show', 'tryaura' )
						: __( 'Hide', 'tryaura' ) }
				</button>
			</div>
			{ /* Every message about the key sits here, under the field. */ }
			{ hasError ? (
				<p
					id={ MESSAGE_ID }
					role="alert"
					className="font-[400] text-[14px] leading-[18px] text-red-700 m-0"
				>
					{ error }
				</p>
			) : (
				<p
					id={ MESSAGE_ID }
					className="font-[400] text-[14px] leading-[18px] text-[rgba(99,99,99,1)] m-0"
				>
					{ __( 'Paste the API key provided by Gemini.', 'tryaura' ) }
				</p>
			) }
		</div>
	);
}
