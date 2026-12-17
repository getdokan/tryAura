import { Camera } from 'lucide-react';
import { __ } from '@wordpress/i18n';
import ImagePreview from './ImagePreview';

const cameraButtonClassName =
	'inline-flex items-center justify-center gap-2 m-0 mx-auto min-h-10 rounded-[5px] border border-solid border-black bg-black px-8 py-2 text-[14px] font-medium leading-5 text-white cursor-pointer hover:bg-[#25252D] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25252D] disabled:cursor-not-allowed disabled:opacity-60';

function UseCamera( {
	cameraActive,
	capture,
	videoRef,
	isBusy = false,
	userImages,
	removeUserImage,
	startCamera,
}: {
	cameraActive: boolean;
	capture: any;
	videoRef: any;
	isBusy?: boolean;
	userImages: string[];
	removeUserImage: ( idx: number ) => void;
	startCamera: () => void;
} ) {
	return (
		<div className="w-full">
			{ cameraActive && (
				<div className="w-full flex flex-col gap-[16px]">
					<video
						ref={ videoRef }
						autoPlay
						playsInline
						muted
						className="block w-full h-60 sm:h-72 object-contain bg-black rounded-[5px]"
					/>

					<button
						type="button"
						className={ cameraButtonClassName }
						onClick={ capture }
						disabled={ ! cameraActive || isBusy }
					>
						{ __( 'Capture', 'tryaura' ) }
					</button>
				</div>
			) }

			{ ! cameraActive && userImages.length > 0 && (
				<ImagePreview
					src={ userImages[ 0 ] }
					onChange={ startCamera }
					onRemove={ () => removeUserImage( 0 ) }
					isBusy={ isBusy }
				/>
			) }

			{ ! cameraActive && userImages.length === 0 && (
				<div className="flex w-full flex-col items-center rounded-[5px] border-2 border-dashed border-[#D4D4D8] bg-[#F8F9F8] px-6 py-10">
					<button
						type="button"
						className={ cameraButtonClassName }
						onClick={ startCamera }
						disabled={ isBusy }
					>
						<Camera size={ 16 } aria-hidden="true" />
						{ __( 'Turn on camera', 'tryaura' ) }
					</button>
				</div>
			) }
		</div>
	);
}

export default UseCamera;
