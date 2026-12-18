import { test, expect, Page } from '@playwright/test';
import { loginAsAdmin } from '../../utils/auth';

/**
 * Open the Gemini screen with no key saved, so the spec behaves the same on a
 * reused database. The key test runs server-side; the guard mu-plugin answers
 * every Gemini call with a 200, so any key "passes" here.
 *
 * @param page Playwright page.
 */
async function openDisconnected( page: Page ) {
	await page.goto( '/wp-admin/admin.php?page=tryaura#/settings/gemini' );

	const input = page.locator( '#gemini-api-key' );
	await expect( input ).toBeVisible();

	const disconnect = page.getByRole( 'button', {
		name: 'Disconnect',
		exact: true,
	} );
	if ( await disconnect.isVisible() ) {
		await disconnect.click();
		await expect( input ).toHaveValue( '' );
	}

	return input;
}

test.describe( 'Gemini settings', { tag: '@lite' }, () => {
	test.beforeEach( async ( { page } ) => {
		await loginAsAdmin( page );
	} );

	test( 'saves the API key and shows a success message', async ( {
		page,
	} ) => {
		const connect = page.getByRole( 'button', {
			name: 'Connect',
			exact: true,
		} );
		const connected = page.getByText( 'Connected', { exact: true } );

		const input = await openDisconnected( page );
		await input.fill( 'AIza-e2e-test-key' );
		await connect.click();

		await expect(
			page.getByText( 'Gemini API settings saved successfully!' )
		).toBeVisible();
		await expect( connected ).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Disconnect', exact: true } )
		).toBeVisible();

		// Persisted — the key and the status are still there after a reload.
		await page.reload();
		await expect( page.locator( '#gemini-api-key' ) ).toHaveValue(
			'AIza-e2e-test-key'
		);
		await expect( connected ).toBeVisible();
	} );

	test( 'asks for a key under the field when it is empty', async ( {
		page,
	} ) => {
		const connect = page.getByRole( 'button', {
			name: 'Connect',
			exact: true,
		} );

		await openDisconnected( page );
		await connect.click();

		await expect( page.locator( '#gemini-api-key-message' ) ).toHaveText(
			'Paste your Gemini key first.'
		);
		await expect( connect ).toBeVisible();
	} );
} );
