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
	it( 'names the missing page, with no links', () => {
		setConfig( { requested: 'nope' } );

		render( <ErrorPage /> );

		expect(
			screen.getByRole( 'heading', { name: 'Page not found' } )
		).toBeInTheDocument();
		expect( screen.getByText( /called “nope”/ ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );

	it( 'falls back to a generic message without a requested slug', () => {
		setConfig( {} );

		render( <ErrorPage /> );

		expect( screen.getByText( /does not exist/ ) ).toBeInTheDocument();
	} );
} );
