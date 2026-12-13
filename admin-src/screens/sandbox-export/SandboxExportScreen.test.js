import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { SandboxExportScreen } from './SandboxExportScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	items: [
		{
			id: 11,
			kind: 'widget',
			slug: 'pricing-grid',
			title: 'Pricing Grid Widget',
			active: true,
		},
	],
	counts: { total: 1, active: 1 },
	zipAvailable: true,
	defaultName: 'Exported Sandbox Suite',
	defaultSlug: 'emcp-exported-sandbox',
};

describe( 'SandboxExportScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders exportable items and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<SandboxExportScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', {
				level: 1,
				name: 'Export as Plugin',
			} )
		).toBeInTheDocument();
		expect( screen.getByText( 'Pricing Grid Widget' ) ).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'builds a plugin ZIP via POST and renders authenticated download link', async () => {
		apiFetch.mockResolvedValueOnce( {
			filename: 'emcp-exported-sandbox.zip',
			downloadUrl:
				'https://example.test/wp-admin/admin-post.php?action=emcp_tools_download_sandbox_export&token=abc',
			count: 1,
			size: 4096,
		} );
		render(
			<AppProviders>
				<SandboxExportScreen data={ sampleData } />
			</AppProviders>
		);
		const nameInput = screen.getByLabelText( 'Plugin Name' );
		await userEvent.clear( nameInput );
		await userEvent.type( nameInput, 'Custom Export' );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Build Plugin ZIP' } )
		);
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/sandbox/export',
			method: 'POST',
			data: expect.objectContaining( { name: 'Custom Export' } ),
		} );
		expect(
			await screen.findByRole( 'link', { name: 'Download ZIP' } )
		).toHaveAttribute(
			'href',
			'https://example.test/wp-admin/admin-post.php?action=emcp_tools_download_sandbox_export&token=abc'
		);
	} );
} );
