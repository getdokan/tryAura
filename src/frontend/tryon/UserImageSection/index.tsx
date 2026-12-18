import { __ } from '@wordpress/i18n';
import { GroupButton } from '../../../components';
import { Camera, Lightbulb, ShieldCheck, UploadCloud } from 'lucide-react';
import UploadImage from './UploadImage';
import UseCamera from './UseCamera';

function Index( {
	onFileChange,
	userImages,
	removeUserImage,
	videoRef,
	capture,
	cameraActive,
	setActiveTab,
	startCamera,
	stopCamera,
	activeTab,
	setUserImages,
	error,
	isBusy,
} ) {
	return (
		<div className="w-full sm:w-1/3">
			<h3 className="m-0 mb-[16px] font-[500] text-[14px] leading-5 text-[#25252D]">
				{ __( 'Your photo', 'tryaura' ) }
			</h3>
			<GroupButton
				options={ [
					{
						label: __( 'Upload photo', 'tryaura' ),
						value: 'upload',
						icon: <UploadCloud size={ 16 } />,
						className: 'w-1/2',
					},
					{
						label: __( 'Use camera', 'tryaura' ),
						value: 'camera',
						icon: <Camera size={ 16 } />,
						className: 'w-1/2',
					},
				] }
				onClick={ ( value ) => {
					setUserImages( [] );
					setActiveTab( value );

					if ( value === 'camera' ) {
						startCamera();
					} else {
						stopCamera();
					}
				} }
				value={ activeTab }
				className="mb-4 flex w-full"
				disabled={ isBusy }
			/>
			<div className="flex flex-wrap gap-[8px] w-full">
				{ activeTab === 'upload' && (
					<UploadImage
						onFileChange={ onFileChange }
						userImages={ userImages }
						removeUserImage={ removeUserImage }
						isBusy={ isBusy }
					/>
				) }

				{ activeTab === 'camera' && (
					<UseCamera
						videoRef={ videoRef }
						capture={ capture }
						cameraActive={ cameraActive }
						userImages={ userImages }
						removeUserImage={ removeUserImage }
						startCamera={ startCamera }
						isBusy={ isBusy }
					/>
				) }
			</div>

			{ error ? (
				<p
					role="alert"
					className="m-0 mt-2 text-[13px] leading-[18px] text-[#B32D2E]"
				>
					{ error }
				</p>
			) : null }

			<ul className="m-0 mt-3 p-0 list-none flex flex-col gap-2 text-[12px] leading-[18px] text-[#5C5C66]">
				<li className="m-0 flex flex-row items-start gap-1.5">
					<Lightbulb
						size={ 14 }
						className="shrink-0 mt-[2px]"
						aria-hidden="true"
					/>
					<span>
						{ __(
							'Best results: face the camera, good light, head and shoulders in view',
							'tryaura'
						) }
					</span>
				</li>
				<li className="m-0 flex flex-row items-start gap-1.5">
					<ShieldCheck
						size={ 14 }
						className="shrink-0 mt-[2px]"
						aria-hidden="true"
					/>
					<span>
						{ __(
							"Your photo is sent to Google's AI service to create the preview. It is not saved on this store.",
							'tryaura'
						) }
					</span>
				</li>
			</ul>
		</div>
	);
}

export default Index;
