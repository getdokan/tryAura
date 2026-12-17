import { useRef } from '@wordpress/element';
import { User } from 'lucide-react';
import { __, sprintf } from '@wordpress/i18n';
import ImagePreview from './ImagePreview';
import { ACCEPTED_PHOTO_TYPES, getMaxPhotoMb } from './photo';

function UploadImage( {
	onFileChange,
	userImages,
	removeUserImage,
	isBusy = false,
}: {
	onFileChange: any;
	userImages: string[];
	removeUserImage: ( idx: number ) => void;
	isBusy?: boolean;
} ) {
	const inputRef = useRef< HTMLInputElement | null >( null );
	const hasPhoto = userImages.length > 0;

	return (
		<div className="w-full flex flex-col gap-2">
			{ /* Visually hidden, not display:none, so keyboard users can reach it. */ }
			<input
				ref={ inputRef }
				type="file"
				id="image-upload"
				accept={ ACCEPTED_PHOTO_TYPES.join( ',' ) }
				multiple={ false }
				onChange={ onFileChange }
				disabled={ isBusy }
				tabIndex={ hasPhoto ? -1 : 0 }
				className="peer sr-only"
				aria-describedby="tryaura-tryon-photo-format"
			/>

			{ hasPhoto ? (
				<ImagePreview
					src={ userImages[ 0 ] }
					onChange={ () => inputRef.current?.click() }
					onRemove={ () => removeUserImage( 0 ) }
					isBusy={ isBusy }
				/>
			) : (
				<label
					htmlFor="image-upload"
					className="block m-0 cursor-pointer rounded-[5px] border-2 border-dashed border-[#D4D4D8] bg-[#F8F9F8] px-6 py-10 text-center transition-colors duration-200 hover:border-[#828282] peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[#25252D]"
				>
					<User
						size={ 20 }
						className="mx-auto text-[#5C5C66]"
						aria-hidden="true"
					/>
					<span className="block mt-[6px] text-[14px] font-[600] text-primary">
						{ __( 'Add your photo', 'tryaura' ) }
					</span>
					<span className="block mt-[2px] text-[12px] leading-[18px] text-[#5C5C66]">
						{ __( 'Select a photo from your device', 'tryaura' ) }
					</span>
				</label>
			) }

			<p
				id="tryaura-tryon-photo-format"
				className="m-0 text-[12px] leading-[18px] text-[#5C5C66]"
			>
				{ sprintf(
					/* translators: %s: largest photo size accepted, in MB. */
					__( 'JPG or PNG, up to %s MB', 'tryaura' ),
					getMaxPhotoMb()
				) }
			</p>
		</div>
	);
}

export default UploadImage;
