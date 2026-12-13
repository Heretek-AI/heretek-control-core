import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { axe } from 'jest-axe';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { AiChatScreen } from './AiChatScreen';

jest.mock( '@wordpress/api-fetch' );

const sampleData = {
	enabled: true,
	provider: 'openai',
	model: 'gpt-4o',
	customEndpoint: 'http://localhost:11434/v1/chat/completions',
	hasKey: true,
	providers: {
		openai: {
			name: 'OpenAI',
			models: [ 'gpt-4o', 'gpt-4o-mini' ],
		},
		anthropic: {
			name: 'Anthropic',
			models: [ 'claude-3-5-sonnet-20241022' ],
		},
	},
	suggestions: [
		{
			id: 'audit',
			label: 'Audit site setup',
			prompt: 'Inspect active builders.',
		},
	],
	chatEndpoint: '/emcp/v1/chat',
};

describe( 'AiChatScreen', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'renders chat interface, provider settings, and passes axe', async () => {
		const { container } = render(
			<AppProviders>
				<AiChatScreen data={ sampleData } />
			</AppProviders>
		);
		expect(
			screen.getByRole( 'heading', { level: 1, name: 'AI Chat' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Audit site setup' } )
		).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();
	} );

	it( 'saves provider settings with custom model and types message without crashing', async () => {
		apiFetch.mockResolvedValueOnce( sampleData );
		render(
			<AppProviders>
				<AiChatScreen data={ sampleData } />
			</AppProviders>
		);
		const messageBox = screen.getByLabelText( 'Message' );
		await userEvent.type( messageBox, 'Hello site' );
		expect( messageBox ).toHaveValue( 'Hello site' );

		const modelInput = screen.getByLabelText( 'Model' );
		await userEvent.clear( modelInput );
		await userEvent.type( modelInput, 'my-local-model' );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save Settings' } )
		);
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/emcp-tools/v1/admin/ai-chat/settings',
			method: 'POST',
			data: expect.objectContaining( {
				model: 'my-local-model',
			} ),
		} );
	} );
} );
