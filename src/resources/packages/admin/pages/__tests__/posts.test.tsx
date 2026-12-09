import { fireEvent, render, screen } from '@testing-library/react';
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

	it( 'hides the AI switch and tells non-managers to ask an administrator when no provider is connected', () => {
		render( <PostsPage /> );

		expect(
			screen.queryByRole( 'switch', { name: /AI/i } )
		).not.toBeInTheDocument();
		expect(
			screen.getByText(
				'Ask a site administrator to connect an AI provider in Settings > Connectors.'
			)
		).toBeInTheDocument();
	} );

	it( 'points to Connectors for a site manager with no provider', () => {
		( window as any ).fakerpressPageConfig.data.can_manage_ai = true;
		( window as any ).fakerpressPageConfig.data.ai_connectors_url =
			'http://localhost/wp-admin/options-connectors.php';

		render( <PostsPage /> );

		expect(
			screen.getByText(
				'Connect an AI provider in Settings > Connectors to generate posts with AI.'
			)
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Open Connectors' } )
		).toBeInTheDocument();
	} );

	it( 'offers the AI switch once a provider is connected', () => {
		( window as any ).fakerpressPageConfig.data.has_ai_provider = true;
		( window as any ).fakerpressPageConfig.data.can_use_ai = true;
		( window as any ).fakerpressPageConfig.data.can_manage_ai = true;
		( window as any ).fakerpressPageConfig.data.ai_connectors_url =
			'http://localhost/wp-admin/options-connectors.php';

		render( <PostsPage /> );

		expect(
			screen.getByText( 'Generate titles and content with AI' )
		).toBeInTheDocument();
	} );

	it( 'hides the AI switch for non-managers even when a provider is connected', () => {
		( window as any ).fakerpressPageConfig.data.has_ai_provider = true;
		( window as any ).fakerpressPageConfig.data.can_use_ai = false;

		render( <PostsPage /> );

		expect(
			screen.queryByRole( 'switch', { name: /AI/i } )
		).not.toBeInTheDocument();
		expect(
			screen.getByText(
				'Only users who can manage the site can generate posts with AI.'
			)
		).toBeInTheDocument();
	} );

	it( 'shows the prompt only while AI is on', () => {
		( window as any ).fakerpressPageConfig.data.has_ai_provider = true;
		( window as any ).fakerpressPageConfig.data.can_use_ai = true;
		( window as any ).fakerpressPageConfig.data.can_manage_ai = true;

		render( <PostsPage /> );

		expect(
			screen.queryByLabelText( 'AI Prompt' )
		).not.toBeInTheDocument();

		const aiSwitch = screen.getByRole( 'switch', {
			name: 'Generate titles and content with AI',
		} );

		fireEvent.click( aiSwitch );

		expect( screen.getByLabelText( 'AI Prompt' ) ).toBeInTheDocument();
		// The provider picks the model, so there is no model input to fill in.
		expect( screen.queryByLabelText( 'AI Model' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'HTML Tags' ) ).not.toBeInTheDocument();

		fireEvent.click( aiSwitch );

		expect(
			screen.queryByLabelText( 'AI Prompt' )
		).not.toBeInTheDocument();
		expect( screen.getByText( 'HTML Tags' ) ).toBeInTheDocument();
	} );
} );
