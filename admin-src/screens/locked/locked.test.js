import { render, screen } from '@testing-library/react';
import { axe } from 'jest-axe';
import { LockedScreen } from './LockedScreen';

const data = {
	title: 'AI Chat',
	description: 'Chat with any AI model in the admin and the editors.',
	bullets: [
		'Build pages by describing them',
		'Edit the page you are on',
		'Bring your own API key',
	],
	upgrade_url: 'https://emcptools.com/pricing?upgrade=1',
	compare_url: 'https://emcptools.com/pricing',
};

it( 'shows the Pro feature summary without external upgrade links', async () => {
	const { container } = render( <LockedScreen data={ data } /> );
	expect( screen.getByRole( 'heading', { level: 1 } ) ).toHaveTextContent(
		'AI Chat'
	);
	expect( screen.getByText( 'Pro' ) ).toHaveClass( 'eui-badge--tier-pro' );
	expect( screen.getAllByRole( 'listitem' ) ).toHaveLength( 3 );
	expect(
		screen.queryByRole( 'link', { name: /Upgrade to Pro|Compare plans/ } )
	).not.toBeInTheDocument();
	expect( await axe( container ) ).toHaveNoViolations();
} );
