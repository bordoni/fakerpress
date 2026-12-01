import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import '@testing-library/jest-dom';
import ScramblePage from '../scramble';

describe( 'ScramblePage', () => {
	beforeEach( () => {
		( window as any ).fakerpressPageConfig = {
			page: 'scramble',
			restRoot: 'http://localhost/wp-json/',
			restNonce: 'test-nonce',
			requestNonce: 'scramble-request-nonce',
			ajaxUrl: 'http://localhost/wp-admin/admin-ajax.php',
			ajaxNonces: {},
			data: {
				scramble_phrase: 'Scramble!',
				batch_limit: 500,
			},
		};
	} );

	const phraseInput = () =>
		screen.getByPlaceholderText( 'Scramble the real data away!' );

	it( 'warns that the change is irreversible and states the batch limit', () => {
		render( <ScramblePage /> );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			/cannot be undone/i
		);
		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			/up to 500 users/
		);
	} );

	it( 'keeps the Scramble! button disabled until the phrase matches', async () => {
		render( <ScramblePage /> );

		const button = screen.getByRole( 'button', { name: 'Scramble!' } );
		expect( button ).toBeDisabled();

		await userEvent.type( phraseInput(), 'hello' );
		expect( button ).toBeDisabled();

		await userEvent.clear( phraseInput() );
		await userEvent.type( phraseInput(), 'scramble' );
		expect( button ).not.toBeDisabled();
	} );

	it( 'posts the view request nonce and the phrase after confirming', async () => {
		let submitted: HTMLFormElement | null = null;
		const submit = jest
			.spyOn( HTMLFormElement.prototype, 'submit' )
			.mockImplementation( function ( this: HTMLFormElement ) {
				submitted = this;
			} );

		render( <ScramblePage /> );

		await userEvent.type( phraseInput(), 'Scramble!' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Scramble!' } )
		);
		expect( submit ).not.toHaveBeenCalled();

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Scramble Users' } )
		);

		expect( submit ).toHaveBeenCalledTimes( 1 );
		const data = new FormData( submitted! );
		expect( data.getAll( '_wpnonce' ) ).toEqual( [
			'scramble-request-nonce',
		] );
		expect( data.get( 'fakerpress[scramble_phrase]' ) ).toBe( 'Scramble!' );
		expect( data.get( 'fakerpress[actions][scramble]' ) ).toBe( '1' );

		submit.mockRestore();
	} );
} );
