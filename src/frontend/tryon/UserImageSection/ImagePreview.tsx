import { __ } from '@wordpress/i18n';
import { RefreshCw, Trash2 } from 'lucide-react';

const actionClassName =
	'inline-flex flex-1 items-center justify-center gap-1.5 m-0 min-h-9 rounded-[5px] border border-solid border-[#D4D4D8] bg-white px-3 py-1.5 text-[13px] font-medium leading-[18px] text-[#25252D] cursor-pointer hover:bg-[#F4F4F5] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25252D] disabled:cursor-not-allowed disabled:opacity-60';

/**
 * Shopper photo, fitted inside its box, with Change photo and Remove.
 *
 * @param props          Props.
 * @param props.src      Photo data URL.
 * @param props.onChange Opens the file picker or the camera again.
 * @param props.onRemove Removes the photo.
 * @param props.isBusy   Whether a try-on is being created.
 */
function ImagePreview( {
	src,
	onChange,
	onRemove,
	isBusy = false,
}: {
	src: string;
	onChange: () => void;
	onRemove: () => void;
	isBusy?: boolean;
} ) {
	return (
		<div className="flex w-full flex-col gap-2">
			<div className="w-full overflow-hidden rounded-[5px] border border-solid border-[#E0E0E0] bg-[#F8F9F8]">
				<img
					src={ src }
					alt={ __( 'Your photo', 'tryaura' ) }
					className="block w-full h-60 sm:h-72 object-contain"
				/>
			</div>
			<div className="flex w-full flex-row gap-2">
				<button
					type="button"
					className={ actionClassName }
					onClick={ onChange }
					disabled={ isBusy }
				>
					<RefreshCw size={ 14 } aria-hidden="true" />
					{ __( 'Change photo', 'tryaura' ) }
				</button>
				<button
					type="button"
					className={ actionClassName }
					onClick={ onRemove }
					disabled={ isBusy }
				>
					<Trash2 size={ 14 } aria-hidden="true" />
					{ __( 'Remove', 'tryaura' ) }
				</button>
			</div>
		</div>
	);
}

export default ImagePreview;
