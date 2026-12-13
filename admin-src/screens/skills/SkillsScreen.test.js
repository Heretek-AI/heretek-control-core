import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { SkillsScreen } from './SkillsScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	bundled: [
		{
			slug: 'elementor-landing',
			name: 'Elementor Landing Page',
			description: 'Build a conversion-focused landing page.',
		},
	],
	custom: [
		{
			slug: 'acme-voice',
			name: 'Acme Brand Voice',
			description: 'Copy guidelines for Acme Corp.',
			content: '# Acme Voice\n\nKeep sentences short.',
			updated_at: '2026-12-13 10:00:00',
		},
	],
	downloadUrl: 'https://example.test/skills.zip',
};

describe( 'SkillsScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders bundled skills, switches to custom, and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<SkillsScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', { level: 1, name: 'Agent Skills' } )
		).toBeInTheDocument();
		expect(
			screen.getByText( 'Elementor Landing Page' )
		).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();

		await userEvent.click(
			screen.getByRole( 'button', { name: /Custom\s+1/i } )
		);
		expect( screen.getByText( 'Acme Brand Voice' ) ).toBeInTheDocument();
	} );

	it( 'creates a custom skill via POST', async () => {
		apiFetch.mockResolvedValueOnce( {
			...sampleData,
			custom: [
				...sampleData.custom,
				{
					slug: 'new-skill',
					name: 'New Skill',
					description: 'Desc',
					content: '# Hello',
				},
			],
		} );
		render(
			<AppProviders>
				<SkillsScreen data={ sampleData } />
			</AppProviders>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'New Custom Skill' } )
		);
		await userEvent.type(
			screen.getByPlaceholderText( 'site-brand-guide' ),
			'new-skill'
		);
		await userEvent.type(
			screen.getByPlaceholderText( 'Site Brand Guide' ),
			'New Skill'
		);
		const textboxes = screen.getAllByRole( 'textbox' );
		await userEvent.type( textboxes[ textboxes.length - 1 ], '# Hello' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save Skill' } )
		);

		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/skills/custom',
			method: 'POST',
		} );
	} );
} );
