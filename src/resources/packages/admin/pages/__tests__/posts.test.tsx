import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import PostsPage from '../posts';

describe( 'PostsPage', () => {
	beforeEach( () => {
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
		expect( screen.getByText( 'Title Template' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Content Template' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Excerpt Template' ) ).toBeInTheDocument();
	} );

	it( 'renders template inputs with token help', () => {
		render( <PostsPage /> );

		expect( screen.getByLabelText( 'Title Template' ) ).toHaveAttribute(
			'placeholder',
			'For example: Lesson {% index %}'
		);
		expect( screen.getByLabelText( 'Content Template' ) ).toHaveAttribute(
			'rows',
			'4'
		);
		expect( screen.getByLabelText( 'Excerpt Template' ) ).toHaveAttribute(
			'rows',
			'2'
		);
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
} );
