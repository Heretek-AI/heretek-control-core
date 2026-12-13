import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { BackupScreen } from './BackupScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	archives: [
		{
			filename: 'site-2026-12-13.zip',
			type: 'full',
			size: 2048000,
			created_at: '2026-12-13 09:00:00',
		},
	],
	targets: [
		{
			id: 7,
			label: 'Staging',
			url: 'https://staging.example.test',
		},
	],
	restoreLog: [],
	backupDir: '/var/www/html/wp-content/uploads/emcp-backups',
};

describe( 'BackupScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders archives, targets tab, and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<BackupScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', {
				level: 1,
				name: 'Backup & Migrate',
			} )
		).toBeInTheDocument();
		expect( screen.getByText( 'site-2026-12-13.zip' ) ).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();

		await userEvent.click(
			screen.getByRole( 'button', { name: /Remote Targets\s+1/i } )
		);
		expect( screen.getByText( 'Staging' ) ).toBeInTheDocument();
	} );

	it( 'creates a backup archive via POST', async () => {
		apiFetch.mockResolvedValueOnce( {
			...sampleData,
			archives: [
				...sampleData.archives,
				{
					filename: 'pre-deploy.zip',
					type: 'full',
					size: 1024,
					created_at: '2026-12-13 10:00:00',
				},
			],
		} );
		render(
			<AppProviders>
				<BackupScreen data={ sampleData } />
			</AppProviders>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create Backup' } )
		);
		await userEvent.type(
			screen.getByPlaceholderText( 'pre-deploy-snapshot' ),
			'pre-deploy'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Start Backup' } )
		);

		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/backup/create',
			method: 'POST',
		} );
	} );
} );
