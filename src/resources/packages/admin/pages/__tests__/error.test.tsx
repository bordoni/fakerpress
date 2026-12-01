import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import ErrorPage from '../error';

function setConfig( data: Record< string, unknown > ) {
	( window as any ).fakerpressPageConfig = {
		page: 'error',
		restRoot: 'http://localhost/wp-json/',
		restNonce: 'test-nonce',
		requestNonce: 'error-request-nonce',
		ajaxUrl: 'http://localhost/wp-admin/admin-ajax.php',
		ajaxNonces: {},
		data,
	};
}

describe( 'ErrorPage', () => {
	it( 'names the missing page and links back to FakerPress', () => {
		setConfig( {
			requested: 'nope',
			settingsUrl: 'http://localhost/wp-admin/admin.php?page=fakerpress',
			pages: [
				{
					slug: 'posts',
					label: 'Posts',
					url: 'http://localhost/wp-admin/admin.php?page=fakerpress&view=posts',
				},
			],
		} );

		render( <ErrorPage /> );

		expect(
			screen.getByRole( 'heading', { name: 'Page not found' } )
		).toBeInTheDocument();
		expect( screen.getByText( /called “nope”/ ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Go to FakerPress' } )
		).toHaveAttribute(
			'href',
			'http://localhost/wp-admin/admin.php?page=fakerpress'
		);
		expect( screen.getByRole( 'link', { name: /Posts/ } ) ).toHaveAttribute(
			'href',
			'http://localhost/wp-admin/admin.php?page=fakerpress&view=posts'
		);
	} );

	it( 'skips the page list when there is nothing to link to', () => {
		setConfig( { requested: '', settingsUrl: '', pages: [] } );

		render( <ErrorPage /> );

		expect( screen.getByText( /does not exist/ ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'navigation' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );
} );
