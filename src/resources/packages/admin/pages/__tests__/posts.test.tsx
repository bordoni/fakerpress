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

	it( 'tells users without site management to ask an administrator', () => {
		render( <PostsPage /> );

		expect(
			screen.getByText(
				'Ask a site administrator to configure OpenAI in Settings.'
			)
		).toBeInTheDocument();
	} );

	it( 'points to Settings for a site manager with no key', () => {
		( window as any ).fakerpressPageConfig.data.can_manage_openai = true;
		( window as any ).fakerpressPageConfig.data.openai_settings_url =
			'http://localhost/wp-admin/admin.php?page=fakerpress&view=settings';

		render( <PostsPage /> );

		expect(
			screen.getByText(
				'Add an OpenAI API key in Settings to generate posts with AI.'
			)
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Open Settings' } )
		).toBeInTheDocument();
	} );

	it( 'offers the AI switch once a key is saved', () => {
		( window as any ).fakerpressPageConfig.data.has_openai_key = true;
		( window as any ).fakerpressPageConfig.data.can_use_openai = true;
		( window as any ).fakerpressPageConfig.data.can_manage_openai = true;
		( window as any ).fakerpressPageConfig.data.openai_settings_url =
			'http://localhost/wp-admin/admin.php?page=fakerpress&view=settings';

		render( <PostsPage /> );

		expect(
			screen.getByText( 'Generate titles and content with OpenAI' )
		).toBeInTheDocument();
	} );

	it( 'shows the prompt and model only while AI is on', () => {
		( window as any ).fakerpressPageConfig.data.has_openai_key = true;
		( window as any ).fakerpressPageConfig.data.can_use_openai = true;
		( window as any ).fakerpressPageConfig.data.can_manage_openai = true;

		render( <PostsPage /> );

		expect(
			screen.queryByLabelText( 'AI Prompt' )
		).not.toBeInTheDocument();

		const aiSwitch = screen.getByRole( 'switch', {
			name: 'Generate titles and content with OpenAI',
		} );

		fireEvent.click( aiSwitch );

		expect( screen.getByLabelText( 'AI Prompt' ) ).toBeInTheDocument();
		expect( screen.getByLabelText( 'AI Model' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'HTML Tags' ) ).not.toBeInTheDocument();

		fireEvent.click( aiSwitch );

		expect(
			screen.queryByLabelText( 'AI Prompt' )
		).not.toBeInTheDocument();
		expect( screen.getByText( 'HTML Tags' ) ).toBeInTheDocument();
	} );
} );
