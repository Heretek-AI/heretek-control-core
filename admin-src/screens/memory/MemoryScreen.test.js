import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { MemoryScreen } from './MemoryScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	items: [
		{
			id: 1,
			title: 'Flat colors only',
			body: 'Never use gradients in custom widgets.',
			status: 'pending',
			type: 'rule',
		},
		{
			id: 2,
			title: 'Brand primary',
			body: 'Primary surface uses neutral zinc.',
			status: 'publish',
			type: 'style',
		},
	],
	counts: { approved: 1, pending: 1, total: 2 },
	types: [ 'rule', 'fact', 'context', 'style', 'decision' ],
};

describe( 'MemoryScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders memory items, filters, and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<MemoryScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', { level: 1, name: 'Project Memory' } )
		).toBeInTheDocument();
		expect( screen.getByText( 'Flat colors only' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Brand primary' ) ).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'approves a pending memory entry', async () => {
		apiFetch.mockResolvedValueOnce( {
			...sampleData,
			items: [
				{ ...sampleData.items[ 0 ], status: 'publish' },
				sampleData.items[ 1 ],
			],
			counts: { approved: 2, pending: 0, total: 2 },
		} );
		render(
			<AppProviders>
				<MemoryScreen data={ sampleData } />
			</AppProviders>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Approve' } )
		);
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/memory/1',
			method: 'POST',
		} );
	} );
} );
