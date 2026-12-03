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

	it( 'hides the Pixabay search unless that provider is selected', () => {
		render( <AttachmentsPage /> );

		expect(
			screen.queryByText( 'Pixabay search' )
		).not.toBeInTheDocument();
	} );

	it( 'shows the Pixabay search when that provider is selected', () => {
		( window as any ).fakerpressPageConfig.data.image_providers = [
			{ value: 'pixabay', label: 'Pixabay' },
		];

		render( <AttachmentsPage /> );

		expect( screen.getByText( 'Pixabay search' ) ).toBeInTheDocument();
	} );
} );
