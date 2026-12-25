import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import AttachmentsPage from '../attachments';

describe( 'AttachmentsPage', () => {
	beforeEach( () => {
		( window as any ).fakerpressPageConfig = {
			page: 'attachments',
			restRoot: 'http://localhost/wp-json/',
			restNonce: 'test-nonce',
			ajaxUrl: 'http://localhost/wp-admin/admin-ajax.php',
			ajaxNonces: {
				wp_query: 'nonce1',
				search_authors: 'nonce2',
			},
			data: {
				image_providers: [
					{ value: 'placeholder', label: 'Placehold.co' },
				],
				locales: {
					en_US: 'English (United States)',
					fr_FR: 'French (France)',
				},
			},
		};
	} );

	it( 'renders all form fields', () => {
		render( <AttachmentsPage /> );

		expect( screen.getByText( 'Quantity' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Locale' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Width' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Height' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Aspect Ratio' ) ).toBeInTheDocument();
	} );

	it( 'renders Generate button', () => {
		render( <AttachmentsPage /> );

		const generateButton = screen.getByRole( 'button', {
			name: /Generate/i,
		} );
		expect( generateButton ).toBeInTheDocument();
	} );

	it( 'renders checkbox options', () => {
		render( <AttachmentsPage /> );

		expect( screen.getByText( 'Alt Text' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Caption' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Description' ) ).toBeInTheDocument();
	} );

	it( 'hides the Openverse search field for other providers', () => {
		render( <AttachmentsPage /> );

		expect(
			screen.queryByText( 'Openverse Search' )
		).not.toBeInTheDocument();
	} );

	it( 'shows the Openverse search field when Openverse is selected', () => {
		( window as any ).fakerpressPageConfig.data.image_providers = [
			{ value: 'openverse', label: 'Openverse' },
			{ value: 'placeholder', label: 'Placehold.co' },
		];

		render( <AttachmentsPage /> );

		expect( screen.getByText( 'Openverse Search' ) ).toBeInTheDocument();
		expect(
			screen.getByPlaceholderText( 'E.g. mountain landscape' )
		).toHaveAttribute( 'maxlength', '100' );
	} );
} );
