import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { TemplatesScreen } from './TemplatesScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	items: [
		{
			slug: 'saas-hero',
			category: 'landing',
			categoryLabel: 'Landing Pages',
			title: 'SaaS Hero Layout',
			description: 'Clean flat landing page hero.',
			builder: 'elementor',
		},
	],
	categories: [ { slug: 'landing', name: 'Landing Pages', count: 1 } ],
	total: 1,
	page: 1,
	pages: 1,
};

describe( 'TemplatesScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders template cards and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<TemplatesScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', { level: 1, name: 'Templates' } )
		).toBeInTheDocument();
		expect( screen.getByText( 'SaaS Hero Layout' ) ).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'creates a draft page from a template via POST', async () => {
		apiFetch.mockResolvedValueOnce( { postId: 42 } );
		render(
			<AppProviders>
				<TemplatesScreen data={ sampleData } />
			</AppProviders>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create Draft Page' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Create Draft' } )
		);

		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/templates/apply',
			method: 'POST',
		} );
	} );
} );
