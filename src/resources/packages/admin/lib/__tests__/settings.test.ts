import { mergeSettings } from '../settings';

describe( 'mergeSettings', () => {
	const defaults = {
		qty: { min: 3, max: 12 },
		locale: 'en_US',
		post_type: [] as string[],
		use_html: true,
		meta: [] as unknown[],
	};

	it( 'applies a compatible saved value verbatim', () => {
		const merged = mergeSettings( defaults, {
			qty: { min: 7, max: 7 },
			locale: 'fr_FR',
			post_type: [ 'post' ],
		} );

		expect( merged.qty ).toEqual( { min: 7, max: 7 } );
		expect( merged.locale ).toBe( 'fr_FR' );
		expect( merged.post_type ).toEqual( [ 'post' ] );
		expect( merged.use_html ).toBe( true );
	} );

	it( 'keeps omitted nested bounds cleared instead of restoring defaults', () => {
		// A saved { min: 7 } means "no maximum": loading must not fill max back in.
		// (`undefined` values drop to absent keys on the JSON round trip.)
		expect( mergeSettings( defaults, { qty: { min: 7 } } ).qty ).toEqual( {
			min: 7,
		} );
		expect( mergeSettings( defaults, { qty: { max: 1 } } ).qty ).toEqual( {
			max: 1,
		} );
	} );

	it( 'fills a whole field that the preset does not carry with its default', () => {
		// e.g. a new form field added in a later version: an older preset omits it.
		const merged = mergeSettings( defaults, { locale: 'fr_FR' } );

		expect( merged.qty ).toEqual( { min: 3, max: 12 } );
		expect( merged.meta ).toEqual( [] );
	} );

	it( 'falls back to the default for a type-incompatible value', () => {
		expect(
			mergeSettings( defaults, { qty: { min: 'oops', max: 5 } } ).qty
		).toEqual( { min: 3, max: 12 } );
		expect(
			mergeSettings( defaults, { post_type: 'post' } ).post_type
		).toEqual( [] );

		// The element shape is only known when the default has elements to compare
		// against, so incompatible array items are caught only with a non-empty default.
		const withTypedArray = {
			...defaults,
			post_type: [ 'post' ],
		};
		expect(
			mergeSettings( withTypedArray, { post_type: [ 'post', 42 ] } )
				.post_type
		).toEqual( [ 'post' ] );
	} );

	it( 'ignores a non-object payload entirely', () => {
		expect( mergeSettings( defaults, undefined ) ).toBe( defaults );
		expect( mergeSettings( defaults, 'saved' ) ).toBe( defaults );
		expect( mergeSettings( defaults, [ 'a', 'b' ] ) ).toBe( defaults );
	} );

	it( 'does not pad saved arrays with default elements', () => {
		const withMeta = {
			...defaults,
			meta: [
				{
					type: 'numbers',
					name: '_score',
					config: { number: [ 0, 100 ] },
				},
			],
		};

		const merged = mergeSettings( withMeta, {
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
		} );

		// Still a single rule: the saved list replaces the default list wholesale.
		expect( merged.meta ).toHaveLength( 1 );
	} );
} );
