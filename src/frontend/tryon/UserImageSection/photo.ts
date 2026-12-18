import { applyFilters } from '@wordpress/hooks';

/**
 * Photo types the try-on accepts from an upload. Kept in step with the
 * `accept` attribute of the file input and the "JPG or PNG" copy.
 */
export const ACCEPTED_PHOTO_TYPES = [ 'image/jpeg', 'image/png' ];

const ACCEPTED_PHOTO_EXTENSIONS = /\.(jpe?g|png)$/i;

/**
 * Largest upload accepted, in MB.
 *
 * The photo is downscaled before it is sent (see preparePhotoForUpload), so
 * the request stays small whatever the store's PHP `post_max_size`. This
 * limit keeps the browser from decoding very large files on phones, and
 * keeps the fallback (sending the original when the browser cannot
 * downscale) under Gemini's 20 MB inline request limit after base64.
 */
const DEFAULT_MAX_PHOTO_MB = 10;

/**
 * Longest side, in pixels, of the photo that is sent to the AI service.
 */
const DEFAULT_MAX_PHOTO_DIMENSION = 2048;

/**
 * Get the largest accepted upload size in MB.
 *
 * @return Size in MB.
 */
export const getMaxPhotoMb = (): number => {
	const mb = Number(
		applyFilters( 'tryaura.tryon.max_photo_size_mb', DEFAULT_MAX_PHOTO_MB )
	);

	return mb > 0 ? mb : DEFAULT_MAX_PHOTO_MB;
};

/**
 * Whether the file is a JPG or PNG. Falls back to the file name when the
 * browser does not report a type.
 *
 * @param file Selected file.
 * @return True when accepted.
 */
export const isAcceptedPhotoType = ( file: File ): boolean => {
	if ( file.type ) {
		return ACCEPTED_PHOTO_TYPES.includes( file.type );
	}

	return ACCEPTED_PHOTO_EXTENSIONS.test( file.name || '' );
};

/**
 * Whether the file is within the size limit.
 *
 * @param file Selected file.
 * @return True when accepted.
 */
export const isAcceptedPhotoSize = ( file: File ): boolean =>
	file.size <= getMaxPhotoMb() * 1024 * 1024;

const loadImage = ( src: string ): Promise< HTMLImageElement > =>
	new Promise( ( resolve, reject ) => {
		const img = new window.Image();
		img.onload = () => resolve( img );
		img.onerror = reject;
		img.src = src;
	} );

/**
 * Downscale and re-encode the shopper photo as JPEG before it is sent.
 *
 * Keeps the request well under the server and AI service limits, applies the
 * EXIF orientation and drops photo metadata such as location. Falls back to
 * the original data URL if the browser cannot decode or draw the image.
 * Return 0 from `tryaura.tryon.photo_max_dimension` to send the original.
 *
 * @param dataUrl Photo as a data URL.
 * @return Photo to send, as a data URL.
 */
export const preparePhotoForUpload = async (
	dataUrl: string
): Promise< string > => {
	const maxDimension = Number(
		applyFilters(
			'tryaura.tryon.photo_max_dimension',
			DEFAULT_MAX_PHOTO_DIMENSION
		)
	);

	if ( ! maxDimension || maxDimension <= 0 ) {
		return dataUrl;
	}

	try {
		const img = await loadImage( dataUrl );
		const width = img.naturalWidth;
		const height = img.naturalHeight;

		if ( ! width || ! height ) {
			return dataUrl;
		}

		const scale = Math.min( 1, maxDimension / Math.max( width, height ) );
		const canvas = document.createElement( 'canvas' );
		canvas.width = Math.max( 1, Math.round( width * scale ) );
		canvas.height = Math.max( 1, Math.round( height * scale ) );

		const ctx = canvas.getContext( '2d' );
		if ( ! ctx ) {
			return dataUrl;
		}

		// JPEG has no transparency: paint transparent PNG areas white.
		ctx.fillStyle = '#ffffff';
		ctx.fillRect( 0, 0, canvas.width, canvas.height );
		ctx.drawImage( img, 0, 0, canvas.width, canvas.height );

		const output = canvas.toDataURL( 'image/jpeg', 0.92 );

		return output.startsWith( 'data:image/jpeg' ) ? output : dataUrl;
	} catch {
		return dataUrl;
	}
};
