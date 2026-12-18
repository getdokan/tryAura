import geminiLogo from '../assets/geminiLogo.svg';
import { __ } from '@wordpress/i18n';
import SettingItemCard from '../components/SettingItemCard';
import ConnectionBadge from './ConnectionBadge';
import useGeminiConnection, {
	isGeminiSettingsReadonly,
} from './useGeminiConnection';

declare global {
	interface Window {
		// eslint-disable-line @typescript-eslint/consistent-type-definitions
		tryAura?: {
			restUrl: string;
			nonce: string;
			apiKey: string;
			optionKey: string;
		};
	}
}

function Index() {
	// Stored status; re-tests the saved key in the background when needed.
	const { display, fetching } = useGeminiConnection();

	return (
		<SettingItemCard
			icon={ <img src={ geminiLogo } alt="gemini logo" /> }
			title={ __( 'Gemini API', 'tryaura' ) }
			badge={
				<ConnectionBadge
					display={ display }
					tone="soft"
					className="rounded py-1 px-3 text-[14px] leading-[20px] font-normal"
				/>
			}
			subTitle={ __(
				'This key authenticates requests between your store and TryAura services.',
				'tryaura'
			) }
			link={ '/settings/gemini' }
			linkText={ __( 'Configure', 'tryaura' ) }
			loading={ fetching }
			disabledLink={ isGeminiSettingsReadonly() }
		/>
	);
}

export default Index;
