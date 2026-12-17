import { __ } from '@wordpress/i18n';
import { forwardRef, useState, useEffect, useRef } from '@wordpress/element';
import Star from '../../../images/star.gif';
import Congrats from '../../../images/congrats.gif';
import { twMerge } from 'tailwind-merge';
import { Button } from '../../../components';

type OutputProps = {
	generatedUrl: string | null;
	message: string;
	isBusy: boolean;
	status: string;
	onCancel?: () => void;
};

const Output = forwardRef< HTMLDivElement, OutputProps >( function Output(
	{ generatedUrl, message, isBusy, status, onCancel },
	ref
) {
	const [ showCongrats, setShowCongrats ] = useState( false );
	const prevIsBusy = useRef( isBusy );

	useEffect( () => {
		let timer: any;
		if ( prevIsBusy.current && ! isBusy && status === 'done' ) {
			setShowCongrats( true );
			timer = setTimeout( () => setShowCongrats( false ), 2200 );
		}
		prevIsBusy.current = isBusy;
		return () => {
			if ( timer ) {
				clearTimeout( timer );
			}
		};
	}, [ isBusy, status ] );

	useEffect( () => {
		if ( isBusy ) {
			setShowCongrats( false );
		}
	}, [ isBusy ] );

	return (
		<div
			ref={ ref }
			className={ twMerge(
				'w-full sm:w-1/3',
				// On phones, show the wait and the result above the photo.
				( isBusy || generatedUrl ) && 'order-first sm:order-none'
			) }
		>
			<h3 className="m-0 mb-[16px] font-[500] text-[14px] leading-5 text-[#25252D]">
				{ __( 'Your preview', 'tryaura' ) }
			</h3>
			<div role="status" aria-live="polite">
				{ generatedUrl && ! isBusy ? (
					<div className="relative w-full overflow-hidden rounded-[8px] bg-[#F3F4F6]">
						<img
							src={ generatedUrl }
							alt={ __( 'Your try-on preview', 'tryaura' ) }
							className="block w-full h-auto max-h-[60dvh] sm:max-h-[480px] object-contain"
						/>
						{ showCongrats && (
							<div className="absolute inset-0 flex flex-col items-center justify-end pointer-events-none z-10">
								<img
									src={ Congrats }
									className="w-full h-auto"
									alt=""
								/>
							</div>
						) }
					</div>
				) : (
					<div className="bg-[#F3F4F6] rounded-[8px] min-h-[220px] sm:min-h-[300px] flex flex-col gap-2 items-center text-center justify-center p-[16px] font-[500] text-[14px] leading-5 text-[#25252D]">
						{ isBusy ? (
							<>
								<img src={ Star } className="w-8 h-8" alt="" />
								<span>
									{ __(
										'Creating your preview…',
										'tryaura'
									) }
								</span>
								<span className="text-[12px] leading-[18px] font-normal text-[#5C5C66]">
									{ __(
										'This usually takes 10 to 30 seconds.',
										'tryaura'
									) }
								</span>
								{ onCancel && (
									<button
										type="button"
										onClick={ onCancel }
										className="inline-flex items-center justify-center m-0 mt-1 min-h-9 rounded-[5px] border border-solid border-[#D4D4D8] bg-white px-4 py-1.5 text-[13px] font-medium leading-[18px] text-[#25252D] cursor-pointer hover:bg-[#F4F4F5] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25252D]"
									>
										{ __( 'Cancel', 'tryaura' ) }
									</button>
								) }
							</>
						) : (
							<span>{ message }</span>
						) }
					</div>
				) }
			</div>
			{ generatedUrl && ! isBusy ? (
				<div className="flex gap-2 mt-2 justify-center">
					<Button
						type="link"
						className="bg-black hover:bg-black/90"
						href={ generatedUrl }
						download="tryon.png"
					>
						{ __( 'Download', 'tryaura' ) }
					</Button>
				</div>
			) : null }
		</div>
	);
} );

export default Output;
