import { renderHook, act, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { useGenerationPresets } from '../use-generation-presets';

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const id = '11111111-1111-1111-1111-111111111111';

describe( 'useGenerationPresets', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it( 'loads the list for the module on mount', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			success: true,
			data: {
				presets: [
					{
						id,
						module: 'posts',
						name: 'Seed content',
						settings: { qty: { min: 3, max: 12 } },
					},
				],
			},
		} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/fakerpress/v1/presets/posts',
				method: 'GET',
			} )
		);
		expect( result.current.presets[ 0 ].name ).toBe( 'Seed content' );
		expect( result.current.active ).toBeNull();
	} );

	it( 'exposes the selected preset as active', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			success: true,
			data: {
				presets: [
					{
						id,
						module: 'terms',
						name: 'Tags',
						settings: { qty: { min: 1, max: 2 } },
					},
				],
			},
		} );

		const { result } = renderHook( () => useGenerationPresets( 'terms' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		expect( result.current.active?.name ).toBe( 'Tags' );
	} );

	it( 'creates a new preset without an id and returns its id as active', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: { presets: [] },
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					preset: {
						id,
						module: 'posts',
						name: 'Seed content',
						settings: { qty: { min: 3, max: 12 } },
					},
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'posts',
							name: 'Seed content',
							settings: { qty: { min: 3, max: 12 } },
						},
					],
				},
			} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.isLoading ).toBe( false );
		} );

		await act( async () => {
			await result.current.save( 'Seed content', {
				qty: { min: 3, max: 12 },
			} );
		} );

		// The save POST must not include an id, or the server would treat it as an update.
		const saveCall = mockApiFetch.mock.calls.find(
			( [ arg ] ) => arg?.method === 'POST'
		);
		expect( saveCall?.[ 0 ].data ).toEqual( {
			name: 'Seed content',
			settings: { qty: { min: 3, max: 12 } },
		} );
		expect( result.current.active?.id ).toBe( id );
		expect( result.current.presets ).toHaveLength( 1 );
	} );

	it( 'updates the active preset when the name is unchanged', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'users',
							name: 'Authors',
							settings: { roles: [] },
						},
					],
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					preset: {
						id,
						module: 'users',
						name: 'Authors',
						settings: { roles: [ 'editor' ] },
					},
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'users',
							name: 'Authors',
							settings: { roles: [ 'editor' ] },
						},
					],
				},
			} );

		const { result } = renderHook( () => useGenerationPresets( 'users' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		await act( async () => {
			await result.current.save( 'Authors', { roles: [ 'editor' ] } );
		} );

		const saveCall = mockApiFetch.mock.calls.find(
			( [ arg ] ) => arg?.method === 'POST'
		);
		expect( saveCall?.[ 0 ].data ).toEqual( {
			id,
			name: 'Authors',
			settings: { roles: [ 'editor' ] },
		} );
	} );

	it( 'creates a new preset when the active preset name changes', async () => {
		const newId = '22222222-2222-2222-2222-222222222222';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'posts',
							name: 'Old name',
							settings: { qty: { min: 1, max: 1 } },
						},
					],
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					preset: {
						id: newId,
						module: 'posts',
						name: 'New name',
						settings: { qty: { min: 1, max: 1 } },
					},
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id: newId,
							module: 'posts',
							name: 'New name',
							settings: { qty: { min: 1, max: 1 } },
						},
					],
				},
			} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		await act( async () => {
			await result.current.save( 'New name', {
				qty: { min: 1, max: 1 },
			} );
		} );

		const saveCall = mockApiFetch.mock.calls.find(
			( [ arg ] ) => arg?.method === 'POST'
		);
		// A renamed save must not carry the old id, or it would overwrite the old preset.
		expect( saveCall?.[ 0 ].data ).not.toHaveProperty( 'id' );
		expect( result.current.active?.id ).toBe( newId );
	} );

	it( 'deletes the active preset and clears selection', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'comments',
							name: 'Seed',
							settings: { qty: { min: 1, max: 2 } },
						},
					],
				},
			} )
			.mockResolvedValueOnce( { success: true, data: { deleted: true } } )
			.mockResolvedValueOnce( {
				success: true,
				data: { presets: [] },
			} );

		const { result } = renderHook( () =>
			useGenerationPresets( 'comments' )
		);

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		await act( async () => {
			await result.current.remove();
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: `/fakerpress/v1/presets/comments/${ id }`,
				method: 'DELETE',
			} )
		);
		expect( result.current.active ).toBeNull();
		expect( result.current.presets ).toHaveLength( 0 );
	} );

	it( 'surfaces REST errors on load failure', async () => {
		mockApiFetch.mockRejectedValueOnce( {
			code: 'rest_forbidden',
			message: 'Sorry, you are not allowed to do that.',
			data: { status: 403 },
		} );

		const { result } = renderHook( () => useGenerationPresets( 'users' ) );

		await waitFor( () => {
			expect( result.current.error ).toBe(
				'Sorry, you are not allowed to do that.'
			);
		} );
		expect( result.current.presets ).toHaveLength( 0 );
	} );

	it( 'returns false and preserves the active preset when save fails', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'posts',
							name: 'Existing',
							settings: { qty: { min: 3, max: 12 } },
						},
					],
				},
			} )
			.mockRejectedValueOnce( {
				code: 'fakerpress_preset_duplicate_name',
				message:
					'A preset named "Existing" already exists for this module.',
				data: { status: 409 },
			} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		let saved: boolean | undefined;
		await act( async () => {
			saved = await result.current.save( 'Other name', {
				qty: { min: 5, max: 5 },
			} );
		} );

		// Reports failure so the caller keeps the dialog open; selection is untouched.
		expect( saved ).toBe( false );
		expect( result.current.error ).toBe(
			'A preset named "Existing" already exists for this module.'
		);
		expect( result.current.active?.id ).toBe( id );
		expect( result.current.presets ).toHaveLength( 1 );
	} );

	it( 'returns false and keeps the active preset when delete fails', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					presets: [
						{
							id,
							module: 'posts',
							name: 'Keep me',
							settings: { qty: { min: 3, max: 12 } },
						},
					],
				},
			} )
			.mockRejectedValueOnce( {
				code: 'fakerpress_preset_delete_failed',
				message: 'The preset could not be deleted.',
				data: { status: 500 },
			} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.presets ).toHaveLength( 1 );
		} );

		act( () => {
			result.current.load( id );
		} );

		let deleted: boolean | undefined;
		await act( async () => {
			deleted = await result.current.remove();
		} );

		expect( deleted ).toBe( false );
		expect( result.current.active?.id ).toBe( id );
		expect( result.current.error ).toBe(
			'The preset could not be deleted.'
		);
		expect( result.current.presets ).toHaveLength( 1 );
	} );

	it( 'surfaces REST errors on save failure and keeps state', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: { presets: [] },
			} )
			.mockRejectedValueOnce( {
				code: 'fakerpress_preset_duplicate_name',
				message:
					'A preset named "Seed" already exists for this module.',
				data: { status: 409 },
			} );

		const { result } = renderHook( () => useGenerationPresets( 'posts' ) );

		await waitFor( () => {
			expect( result.current.isLoading ).toBe( false );
		} );

		await act( async () => {
			await result.current.save( 'Seed', { qty: { min: 1, max: 1 } } );
		} );

		expect( result.current.error ).toBe(
			'A preset named "Seed" already exists for this module.'
		);
		expect( result.current.active ).toBeNull();
	} );
} );
