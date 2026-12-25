import { render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import PostsPage from '../posts';

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

// jsdom does not implement the pointer/scroll APIs Radix Select uses.
beforeAll( () => {
	Element.prototype.scrollIntoView = jest.fn();
	Element.prototype.hasPointerCapture = jest.fn().mockReturnValue( false );
	Element.prototype.releasePointerCapture = jest.fn();
	Element.prototype.setPointerCapture = jest.fn();
} );

describe( 'PostsPage', () => {
	beforeEach( () => {
		// Reset the shared mock so a leftover implementation cannot leak between tests.
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( undefined );
		( window as any ).fakerpressPageConfig = {
			page: 'posts',
			restRoot: 'http://localhost/wp-json/',
			restNonce: 'test-nonce',
			ajaxUrl: 'http://localhost/wp-admin/admin-ajax.php',
			ajaxNonces: {
				wp_query: 'nonce1',
				search_authors: 'nonce2',
				search_terms: 'nonce3',
			},
			data: {
				post_types: {
					post: { name: 'post', label: 'Posts' },
				},
				taxonomies: {
					category: { name: 'category', label: 'Categories' },
				},
				comment_statuses: [ 'open', 'closed' ],
				html_tags: [ 'h1', 'h2', 'p' ],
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
		render( <PostsPage /> );

		expect(
			screen.getByText( 'Quantity', { selector: '[data-slot="label"]' } )
		).toBeInTheDocument();
		expect( screen.getByText( 'Locale' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Post Type' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Comment Status' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Content Size' ) ).toBeInTheDocument();
	} );

	it( 'renders Generate button', () => {
		render( <PostsPage /> );

		const generateButton = screen.getByRole( 'button', {
			name: /Generate/i,
		} );
		expect( generateButton ).toBeInTheDocument();
	} );

	it( 'renders taxonomy and meta rule sections', () => {
		render( <PostsPage /> );

		expect(
			screen.getByText( 'Taxonomy Field Rules' )
		).toBeInTheDocument();
		expect( screen.getByText( 'Meta Field Rules' ) ).toBeInTheDocument();
	} );

	it( 'loads a preset into the form without generating anything', async () => {
		// Default meta for the page's initial post type; the saved preset carries the
		// same meta name, so loading must not append a second copy.
		( window as any ).fakerpressPageConfig.data.post_types = {
			post: {
				name: 'post',
				label: 'Posts',
				default_meta: [
					{
						type: 'numbers',
						name: '_score',
						config: { number: [ 0, 100 ] },
					},
				],
			},
		};

		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( {
			success: true,
			data: {
				presets: [
					{
						id: '22222222-2222-2222-2222-222222222222',
						module: 'posts',
						name: 'My posts',
						settings: {
							qty: { min: 7, max: 7 },
							post_type: [ 'post' ],
							meta: [
								{
									type: 'text',
									name: '_score',
									weight: 90,
									config: {
										text_type: 'words',
										qty: [ 2, 4 ],
										separator: ' ',
									},
								},
							],
						},
					},
				],
			},
		} );

		const user = userEvent.setup();
		render( <PostsPage /> );

		await user.click(
			screen.getByRole( 'combobox', { name: /Select a preset/i } )
		);

		const option = await screen.findByRole( 'option', {
			name: 'My posts',
		} );
		await user.click( option );

		// Quantity now mirrors the saved preset.
		const minInputs = screen.getAllByPlaceholderText( 'Min' );
		const maxInputs = screen.getAllByPlaceholderText( 'Max' );
		await waitFor( () => {
			expect( minInputs[ 0 ] ).toHaveValue( 7 );
			expect( maxInputs[ 0 ] ).toHaveValue( 7 );
		} );

		// Restored meta keeps exactly the saved rule; default meta was not re-appended.
		const nameInputs = screen.getAllByLabelText( 'Name' );
		await waitFor( () => {
			expect(
				nameInputs.filter(
					( input ) =>
						( input as HTMLInputElement ).value === '_score'
				)
			).toHaveLength( 1 );
		} );

		// Nothing was generated as a side effect of loading the preset.
		const generateCalls = mockApiFetch.mock.calls.filter( ( [ arg ] ) =>
			String( ( arg as { path?: string } )?.path ?? '' ).includes(
				'/generate'
			)
		);
		expect( generateCalls ).toHaveLength( 0 );
	} );
} );
