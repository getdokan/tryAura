import { __ } from '@wordpress/i18n';
import { twMerge } from 'tailwind-merge';
import type { GeminiConnectionDisplay } from './useGeminiConnection';

const LABELS: Record< GeminiConnectionDisplay, () => string > = {
	connected: () => __( 'Connected', 'tryaura' ),
	not_connected: () => __( 'Not Connected', 'tryaura' ),
	checking: () => __( 'Checking…', 'tryaura' ),
};

const TONES = {
	// Status capsule next to the "Gemini Integration" heading.
	solid: {
		connected: 'bg-emerald-600 text-white',
		not_connected: 'bg-slate-600 text-white',
		checking: 'bg-neutral-100 text-neutral-600',
	},
	// Badge on the Settings list card.
	soft: {
		connected: 'bg-green-100 text-green-700',
		not_connected: 'bg-red-100 text-red-700',
		checking: 'bg-neutral-100 text-neutral-600',
	},
};

/**
 * Gemini connection status capsule.
 *
 * @since PLUGIN_SINCE
 *
 * @param props
 * @param props.display   What to show.
 * @param props.tone      `solid` (settings screen) or `soft` (settings card).
 * @param props.className Extra classes.
 */
export default function ConnectionBadge( {
	display,
	tone = 'solid',
	className = '',
}: {
	display: GeminiConnectionDisplay;
	tone?: 'solid' | 'soft';
	className?: string;
} ) {
	return (
		<span
			className={ twMerge(
				'inline-flex items-center rounded-md px-2 py-0.5 text-[12px] font-medium leading-[18px] whitespace-nowrap',
				TONES[ tone ][ display ],
				className
			) }
			role="status"
		>
			{ LABELS[ display ]() }
		</span>
	);
}
