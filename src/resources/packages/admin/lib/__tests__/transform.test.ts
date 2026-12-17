import {
	transformAttachmentsForm,
	transformCommentsForm,
	transformPostsForm,
	transformTermsForm,
	transformUsersForm,
} from '../transform';
import type { MetaRule, TaxonomyRule } from '../types';

const usersForm = ( meta: MetaRule[] ) => ( {
	qty: { min: 1, max: 1 },
	roles: [],
	description_size: { min: 1, max: 5 },
	locale: 'fr_FR',
	use_html: false,
	html_tags: [],
	meta,
} );

const postsForm = (
	taxonomyRules: TaxonomyRule[],
	meta: MetaRule[] = []
) => ( {
	qty: { min: 1, max: 1 },
	date: { preset: 'today', start: '2026-10-17', end: '2026-10-17' },
	locale: 'fr_FR',
	post_type: [ 'post' ],
	parents: [],
	comment_status: [ 'open' ],
	authors: [],
	use_html: false,
	content_size: { min: 1, max: 5 },
	html_tags: [],
	image_providers: [],
	excerpt_size: { min: 1, max: 3 },
	taxonomy_rules: taxonomyRules,
	meta,
} );

describe( 'transform', () => {
	it( 'drops blank meta rules left by the rules UI', () => {
		const result = transformUsersForm(
			usersForm( [
				{ type: '', name: '', weight: 90, config: {} },
				{ type: 'letter', name: '   ', weight: 90, config: {} },
				{ type: 'email', name: ' contact ', weight: 90, config: {} },
			] )
		);

		expect( result.meta ).toEqual( [
			{ type: 'email', name: 'contact', weight: 90 },
		] );
	} );

	it( 'sends no meta when every rule is blank', () => {
		expect(
			transformUsersForm(
				usersForm( [ { type: '', name: '', weight: 90, config: {} } ] )
			).meta
		).toBeUndefined();
	} );

	it( 'orders date config as the handler expects: interval, format, weight', () => {
		const result = transformUsersForm(
			usersForm( [
				{
					type: 'date',
					name: 'event_date',
					weight: 80,
					config: {
						format: 'Y-m-d',
						interval: {
							name: 'today',
							min: '2026-10-17',
							max: '2026-10-17',
						},
					},
				},
			] )
		);

		const [ rule ] = result.meta as Record< string, unknown >[];
		expect( Object.keys( rule ) ).toEqual( [
			'type',
			'name',
			'interval',
			'format',
			'weight',
		] );
		expect( rule.interval ).toEqual( {
			name: 'today',
			min: '2026-10-17',
			max: '2026-10-17',
		} );
	} );

	it( 'keeps attachment weight between providers and sizes', () => {
		const result = transformUsersForm(
			usersForm( [
				{
					type: 'attachment',
					name: '_thumbnail_id',
					weight: 75,
					config: { providers: 'placeholder', store: 'id' },
				},
			] )
		);

		const [ rule ] = result.meta as Record< string, unknown >[];
		expect( Object.keys( rule ) ).toEqual( [
			'type',
			'name',
			'store',
			'providers',
			'weight',
			'width',
			'height',
		] );
	} );

	it( 'drops taxonomy rules without taxonomies', () => {
		const result = transformPostsForm(
			postsForm( [
				{
					taxonomies: [],
					terms: [],
					rate: 85,
					qty: { min: 1, max: 4 },
				},
				{
					taxonomies: [ 'category' ],
					terms: [ 3 ],
					rate: 50,
					qty: { min: 2, max: undefined },
				},
			] )
		);

		expect( result.taxonomy ).toEqual( [
			{
				taxonomies: [ 'category' ],
				terms: [ 3 ],
				rate: 50,
				qty: [ 2, 2 ],
			},
		] );
	} );

	it( 'sends no taxonomy when every rule is blank', () => {
		const result = transformPostsForm(
			postsForm( [
				{
					taxonomies: [],
					terms: [],
					rate: 85,
					qty: { min: 1, max: 4 },
				},
			] )
		);

		expect( result.taxonomy ).toBeUndefined();
	} );

	describe( 'seed', () => {
		it( 'sends the seed when set, zero included', () => {
			expect(
				transformUsersForm( { ...usersForm( [] ), seed: 42 } ).seed
			).toBe( 42 );
			expect(
				transformUsersForm( { ...usersForm( [] ), seed: 0 } ).seed
			).toBe( 0 );
		} );

		it( 'leaves the seed out when empty', () => {
			expect(
				transformUsersForm( { ...usersForm( [] ), seed: null } )
			).not.toHaveProperty( 'seed' );
			expect( transformUsersForm( usersForm( [] ) ) ).not.toHaveProperty(
				'seed'
			);
		} );

		it( 'passes the seed to every module transform', () => {
			const seed = 99;

			expect(
				transformUsersForm( { ...usersForm( [] ), seed } ).seed
			).toBe( seed );
			expect(
				transformPostsForm( { ...postsForm( [] ), seed } ).seed
			).toBe( seed );
			expect(
				transformTermsForm( {
					qty: { min: 1, max: 1 },
					size: { min: 1, max: 1 },
					taxonomies: [],
					locale: 'en_US',
					seed,
					meta: [],
				} ).seed
			).toBe( seed );
			expect(
				transformCommentsForm( {
					type: [],
					post_type: [],
					qty: { min: 1, max: 1 },
					date: {
						preset: 'today',
						start: '2026-10-17',
						end: '2026-10-17',
					},
					locale: 'en_US',
					seed,
					content_size: { min: 1, max: 1 },
					use_html: false,
					html_tags: [],
					meta: [],
				} ).seed
			).toBe( seed );
			expect(
				transformAttachmentsForm( {
					qty: { min: 1, max: 1 },
					date: {
						preset: 'today',
						start: '2026-10-17',
						end: '2026-10-17',
					},
					locale: 'en_US',
					seed,
					provider: 'placeholder',
					width: { min: 100, max: 100 },
					height: { min: undefined, max: undefined },
					aspect_ratio: 1.5,
					parents: [],
					author: [],
					alt_text: false,
					caption: false,
					description: false,
					meta: [],
				} ).seed
			).toBe( seed );
		} );
	} );

	describe( 'module contract (keys and formats the PHP generator modules read)', () => {
		it( 'posts', () => {
			const result = transformPostsForm( {
				...postsForm( [] ),
				post_type: [ 'post', 'page' ],
				parents: [ 4, 5 ],
				comment_status: [ 'open', 'closed' ],
				authors: [ 1, 2 ],
				use_html: true,
				html_tags: [ 'h2', 'p' ],
				image_providers: [ 'placeholder' ],
			} );

			expect( result ).toEqual(
				expect.objectContaining( {
					qty: { min: 1, max: 1 },
					interval_date: { min: '2026-10-17', max: '2026-10-17' },
					locale: 'fr_FR',
					post_types: 'post,page',
					post_parent: '4,5',
					comment_status: 'open,closed',
					author: '1,2',
					use_html: true,
					content_size: [ 1, 5 ],
					html_tags: 'h2,p',
					images_origin: 'placeholder',
					excerpt_size: [ 1, 3 ],
				} )
			);
			expect( result ).not.toHaveProperty( 'quantity' );
			expect( result ).not.toHaveProperty( 'post_type' );
		} );

		it( 'users', () => {
			const result = transformUsersForm( {
				...usersForm( [] ),
				qty: { min: 3, max: 12 },
				roles: [ 'editor', 'author' ],
				use_html: true,
				html_tags: [ 'h3', 'p' ],
			} );

			expect( result ).toEqual( {
				qty: { min: 3, max: 12 },
				roles: 'editor,author',
				description_size: [ 1, 5 ],
				locale: 'fr_FR',
				use_html: true,
				html_tags: 'h3,p',
				meta: undefined,
			} );
		} );

		it( 'terms', () => {
			expect(
				transformTermsForm( {
					qty: { min: 2, max: undefined },
					size: { min: 1, max: 3 },
					taxonomies: [ 'category', 'post_tag' ],
					locale: 'fr_FR',
					meta: [],
				} )
			).toEqual( {
				qty: { min: 2, max: 2 },
				size: [ 1, 3 ],
				taxonomies: 'category,post_tag',
				locale: 'fr_FR',
				meta: undefined,
			} );
		} );

		it( 'comments', () => {
			expect(
				transformCommentsForm( {
					type: [ 'comment' ],
					post_type: [ 'post', 'page' ],
					qty: { min: 1, max: 4 },
					date: { preset: 'custom', start: '2026-10-01', end: '' },
					locale: 'fr_FR',
					content_size: { min: 1, max: 5 },
					use_html: false,
					html_tags: [],
					meta: [],
				} )
			).toEqual( {
				type: 'comment',
				post_types: 'post,page',
				qty: { min: 1, max: 4 },
				interval_date: { min: '2026-10-01' },
				locale: 'fr_FR',
				content_size: [ 1, 5 ],
				use_html: false,
				html_tags: '',
				meta: undefined,
			} );
		} );

		it( 'attachments', () => {
			expect(
				transformAttachmentsForm( {
					qty: { min: 3, max: 12 },
					date: {
						preset: 'today',
						start: '2026-10-17',
						end: '2026-10-17',
					},
					locale: 'fr_FR',
					provider: 'placeholder',
					width: { min: 200, max: 1200 },
					height: { min: undefined, max: undefined },
					aspect_ratio: 1.5,
					parents: [ 9 ],
					author: [ 1, 3 ],
					alt_text: true,
					caption: false,
					description: true,
					meta: [],
				} )
			).toEqual( {
				qty: { min: 3, max: 12 },
				interval_date: { min: '2026-10-17', max: '2026-10-17' },
				locale: 'fr_FR',
				provider: 'placeholder',
				width: { min: 200, max: 1200 },
				height: undefined,
				aspect_ratio: 1.5,
				post_parent: [ 9 ],
				author: '1,3',
				generate_alt_text: true,
				generate_caption: false,
				generate_description: true,
				meta: undefined,
			} );
		} );

		it( 'attachments with one size bound send that exact size', () => {
			const params = transformAttachmentsForm( {
				qty: { min: 1, max: 1 },
				date: {
					preset: 'today',
					start: '2026-10-17',
					end: '2026-10-17',
				},
				locale: 'en_US',
				provider: 'placeholder',
				width: { min: undefined, max: 100 },
				height: { min: undefined, max: 300 },
				aspect_ratio: 1.5,
				parents: [],
				author: [],
				alt_text: false,
				caption: false,
				description: false,
				meta: [],
			} );

			expect( params.width ).toEqual( { min: 100, max: 100 } );
			expect( params.height ).toEqual( { min: 300, max: 300 } );
		} );
	} );
} );
