import { __, sprintf } from '@wordpress/i18n';
import { twMerge } from 'tailwind-merge';
import { CircleCheck } from 'lucide-react';

function Index( {
	productImages,
	selectedProductImages,
	onToggleImage,
	isBusy,
}: {
	productImages: string[];
	selectedProductImages: string[];
	onToggleImage: ( url: string ) => void;
	isBusy: boolean;
} ) {
	return (
		<div className="w-full sm:w-1/3">
			<h3 className="m-0 mb-[16px] font-[500] text-[14px] leading-5 text-[#25252D]">
				{ __( 'Product images', 'tryaura' ) }
			</h3>
			<div className="grid grid-cols-[repeat(auto-fill,minmax(90px,1fr))] gap-2">
				{ productImages.map( ( url, i ) => {
					const isSelected = selectedProductImages.includes( url );
					return (
						<button
							key={ i }
							type="button"
							aria-pressed={ isSelected }
							disabled={ isBusy }
							onClick={ () => onToggleImage( url ) }
							className="relative block m-0 p-0 w-full bg-transparent border-0 rounded-[4px] cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#25252D] disabled:cursor-not-allowed"
						>
							<img
								src={ url }
								alt={ sprintf(
									/* translators: %d: product image number. */
									__( 'Product image %d', 'tryaura' ),
									i + 1
								) }
								className={ twMerge(
									'block w-full aspect-square object-contain rounded-[4px] bg-white',
									isSelected
										? 'border-2 border-solid border-black p-[2px]'
										: 'border border-solid border-[#eee]'
								) }
							/>
							{ isSelected && (
								<CircleCheck
									size={ 16 }
									aria-hidden="true"
									className="absolute top-[4px] right-[4px] bg-white rounded-full text-black"
								/>
							) }
						</button>
					);
				} ) }
			</div>
		</div>
	);
}

export default Index;
