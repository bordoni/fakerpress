import { renderHook, act, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { useGenerateModule } from '../use-generate-module';

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

describe( 'useGenerateModule', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it( 'calls correct REST endpoint', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			generated: 3,
			ids: [ 1, 2, 3 ],
			links: {},
			time: 0.5,
			is_capped: false,
			total: 3,
		} );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 3 } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: expect.stringContaining( 'terms/generate' ),
			} )
		);
	} );

	it( 'sets results on success', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			generated: 3,
			ids: [ 1, 2, 3 ],
			links: {},
			time: 0.5,
			is_capped: false,
			total: 3,
		} );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 3 } );
		} );

		await waitFor( () => {
			expect( result.current.results ).not.toBeNull();
		} );

		expect( result.current.results ).toEqual(
			expect.objectContaining( {
				generated: 3,
				ids: [ 1, 2, 3 ],
				links: [],
				time: 0.5,
			} )
		);
	} );

	it( 'adds up the meta that was not saved across batches', async () => {
		const skipped = ( key: string, count: number ) => ( {
			key,
			message: 'its file path leaves the uploads folder',
			count,
		} );
		mockApiFetch
			.mockResolvedValueOnce( {
				generated: 2,
				ids: [ 1, 2 ],
				links: [],
				time: 0.5,
				is_capped: true,
				total: 3,
				meta_skipped: [ skipped( '_wp_attached_file', 2 ) ],
			} )
			.mockResolvedValueOnce( {
				generated: 1,
				ids: [ 3 ],
				links: [],
				time: 0.5,
				is_capped: false,
				total: 3,
				meta_skipped: [
					skipped( '_wp_attached_file', 1 ),
					skipped( '_wp_attachment_metadata', 1 ),
				],
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 3 } );
		} );

		expect( result.current.results?.metaSkipped ).toEqual( [
			skipped( '_wp_attached_file', 3 ),
			skipped( '_wp_attachment_metadata', 1 ),
		] );
	} );

	it( 'sets error on failure', async () => {
		mockApiFetch.mockRejectedValueOnce( new Error( 'Server error' ) );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 3 } );
		} );

		await waitFor( () => {
			expect( result.current.error ).toBe( 'Server error' );
		} );
	} );

	it( 'handles batched generation', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				generated: 5,
				ids: [ 1, 2, 3, 4, 5 ],
				links: {},
				time: 0.2,
				is_capped: true,
				total: 10,
			} )
			.mockResolvedValueOnce( {
				generated: 5,
				ids: [ 6, 7, 8, 9, 10 ],
				links: {},
				time: 0.2,
				is_capped: false,
				total: 10,
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 10 } );
		} );

		await waitFor( () => {
			expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		} );

		expect( result.current.results ).toEqual(
			expect.objectContaining( {
				generated: 10,
			} )
		);
	} );

	it( 'reads the batch from the { success, data, message } envelope the endpoints return', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			success: true,
			data: {
				generated: 2,
				ids: [ 7, 8 ],
				links: { 7: 'a', 8: 'b' },
				time: 0.2,
			},
			message: 'Successfully generated 2 terms.',
		} );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 2, max: 2 } } );
		} );

		expect( result.current.error ).toBeNull();
		expect( result.current.results ).toEqual(
			expect.objectContaining( {
				generated: 2,
				ids: [ 7, 8 ],
				time: 0.2,
			} )
		);
	} );

	it( 'collects failed items and counts them toward the next offset', async () => {
		const error = { code: 'empty_content', message: 'Content is empty.' };
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 0,
					failed: 5,
					errors: Array( 5 ).fill( error ),
					ids: [],
					links: [],
					time: 0.1,
					is_capped: true,
					offset: 5,
					total: 8,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 2,
					failed: 1,
					errors: [ error ],
					ids: [ 1, 2 ],
					links: [],
					time: 0.1,
					is_capped: false,
					offset: 8,
					total: 8,
				},
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 8 } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ].data ).toEqual(
			expect.objectContaining( { offset: 5, total: 8 } )
		);
		expect( result.current.results ).toEqual(
			expect.objectContaining( {
				generated: 2,
				failed: 6,
				errors: Array( 6 ).fill( error ),
			} )
		);
	} );

	it( 'stops when a capped batch reports no generated or failed items', async () => {
		mockApiFetch.mockResolvedValue( {
			success: true,
			data: {
				generated: 0,
				ids: [],
				links: [],
				time: 0.1,
				is_capped: true,
				offset: 5,
				total: 10,
			},
		} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 10 } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		expect( result.current.results ).toEqual(
			expect.objectContaining( { generated: 0, failed: 0 } )
		);
	} );

	it( 'sends the first batch total back on later batches so the range is not re-rolled', async () => {
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 25,
					ids: [ 1 ],
					links: {},
					time: 1,
					is_capped: true,
					offset: 25,
					total: 40,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 15,
					ids: [ 2 ],
					links: {},
					time: 1,
					is_capped: false,
					offset: 40,
					total: 40,
				},
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 30, max: 50 } } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect( mockApiFetch.mock.calls[ 0 ][ 0 ].data ).not.toHaveProperty(
			'total'
		);
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ].data ).toEqual(
			expect.objectContaining( { offset: 25, total: 40 } )
		);
		expect( result.current.results ).toEqual(
			expect.objectContaining( { generated: 40 } )
		);
	} );

	it( 'keeps every batch: links and items concatenated, raw requests and responses in order', async () => {
		const item = ( id: number ) => ( {
			id,
			title: `Post ${ id }`,
			type: 'post',
			status: 'publish',
			date: null,
			summary: [],
			edit_url: null,
			view_url: null,
			thumbnail: null,
			details: {},
		} );
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 1,
					ids: [ 1 ],
					links: [ '<a>1</a>' ],
					items: [ item( 1 ) ],
					list_url: 'edit.php?post_type=post',
					time: 1,
					is_capped: true,
					offset: 1,
					total: 2,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 1,
					ids: [ 2 ],
					links: [ '<a>2</a>' ],
					items: [ item( 2 ) ],
					time: 1,
					is_capped: false,
					offset: 2,
					total: 2,
				},
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 2, max: 2 } } );
		} );

		const results = result.current.results!;
		// Index-keyed merging used to let batch 2's link overwrite batch 1's.
		expect( results.links ).toEqual( [ '<a>1</a>', '<a>2</a>' ] );
		expect( results.items.map( ( i ) => i.id ) ).toEqual( [ 1, 2 ] );
		expect( results.listUrl ).toBe( 'edit.php?post_type=post' );
		expect( results.batches ).toHaveLength( 2 );
		expect( results.batches[ 1 ].request ).toEqual(
			expect.objectContaining( { offset: 1, total: 2 } )
		);
	} );

	it( 'collects the warnings of every batch, once each', async () => {
		const skipped = {
			code: 'fakerpress_post_type_not_allowed',
			message:
				'Skipped post type "product": you can\'t create and publish Products.',
			data: { field: 'post_types', value: 'product' },
		};
		const unknown = {
			code: 'fakerpress_unknown_post_type',
			message: 'Skipped post type "prodcut": it does not exist.',
			data: { field: 'post_types', value: 'prodcut' },
		};
		mockApiFetch
			.mockResolvedValueOnce( {
				generated: 15,
				ids: [],
				links: [],
				time: 1,
				is_capped: true,
				total: 20,
				warnings: [ skipped, unknown ],
			} )
			.mockResolvedValueOnce( {
				generated: 5,
				ids: [],
				links: [],
				time: 1,
				is_capped: false,
				total: 20,
				warnings: [ skipped, unknown ],
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 20 } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect( result.current.results?.warnings ).toEqual( [
			skipped,
			unknown,
		] );
	} );

	it( 'has no warnings when the response has none', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			generated: 1,
			ids: [ 1 ],
			links: [],
			time: 1,
			is_capped: false,
			total: 1,
		} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 1 } );
		} );

		expect( result.current.results?.warnings ).toEqual( [] );
	} );

	it( 'keeps what a refused request left out', async () => {
		const warning = {
			code: 'fakerpress_unknown_taxonomy',
			message: 'Skipped taxonomy "tgas": it does not exist.',
			data: { field: 'taxonomies', value: 'tgas' },
		};
		mockApiFetch.mockRejectedValueOnce( {
			success: false,
			code: 'fakerpress_no_taxonomy',
			message:
				'Nothing was generated: none of the taxonomies in the request can be used. Skipped taxonomy "tgas": it does not exist.',
			data: { status: 400, warnings: [ warning ] },
		} );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 1 } );
		} );

		expect( result.current.errorDetails ).toEqual(
			expect.objectContaining( {
				code: 'fakerpress_no_taxonomy',
				status: 400,
				warnings: [ warning ],
			} )
		);
	} );

	it( 'keeps the run ID of a first batch that stopped halfway', async () => {
		mockApiFetch.mockRejectedValueOnce( {
			code: 'fakerpress_generation_failed',
			message: 'Generation stopped by an error: Provider exploded.',
			data: {
				status: 500,
				run_id: '01936c1e-8f2a-7c3b-9d4e-5f60718293a4',
				generated: 2,
			},
		} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { quantity: 5 } );
		} );

		expect( result.current.errorDetails?.runId ).toBe(
			'01936c1e-8f2a-7c3b-9d4e-5f60718293a4'
		);
		expect( result.current.errorDetails?.saved ).toBe( 2 );
	} );

	it( 'reads the message, code and status from a REST error body', async () => {
		mockApiFetch.mockRejectedValueOnce( {
			code: 'insufficient_permissions',
			message:
				'Your user needs the "edit_posts" permission to generate posts.',
			data: { status: 403 },
		} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 1, max: 1 } } );
		} );

		// Before, anything that was not an Error showed "An unknown error occurred."
		expect( result.current.error ).toBe(
			'Your user needs the "edit_posts" permission to generate posts.'
		);
		expect( result.current.errorDetails ).toEqual(
			expect.objectContaining( {
				code: 'insufficient_permissions',
				status: 403,
				request: expect.objectContaining( { offset: 0 } ),
			} )
		);
	} );

	it( 'sends the run ID back on later batches', async () => {
		const runId = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 5,
					ids: [ 1, 2, 3, 4, 5 ],
					links: {},
					time: 0.2,
					is_capped: true,
					total: 10,
					run_id: runId,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 5,
					ids: [ 6, 7, 8, 9, 10 ],
					links: {},
					time: 0.2,
					is_capped: false,
					total: 10,
					run_id: runId,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: { run_id: runId, finished: '2026-12-01T12:00:04.000Z' },
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 10, max: 10 } } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 3 );
		expect( mockApiFetch.mock.calls[ 0 ][ 0 ].data ).not.toHaveProperty(
			'run_id'
		);
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ].data ).toEqual(
			expect.objectContaining( { run_id: runId } )
		);
		expect( mockApiFetch.mock.calls[ 2 ][ 0 ] ).toEqual(
			expect.objectContaining( {
				path: '/fakerpress/v1/runs/finish',
				method: 'POST',
				data: { run_id: runId },
			} )
		);
	} );

	it( 'finishes the run once after the last batch', async () => {
		const runId = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 2,
					ids: [ 1, 2 ],
					links: {},
					time: 0.2,
					is_capped: false,
					total: 2,
					run_id: runId,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: { run_id: runId, finished: '2026-12-01T12:00:04.000Z' },
			} );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 2 } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ] ).toEqual(
			expect.objectContaining( {
				path: '/fakerpress/v1/runs/finish',
				method: 'POST',
				data: { run_id: runId },
			} )
		);
		expect( result.current.results ).toEqual(
			expect.objectContaining( { generated: 2 } )
		);
	} );

	it( 'does not fail the run when finishing it fails', async () => {
		const runId = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 2,
					ids: [ 1, 2 ],
					links: {},
					time: 0.2,
					is_capped: false,
					total: 2,
					run_id: runId,
				},
			} )
			.mockRejectedValueOnce( new Error( 'Server error' ) );

		const { result } = renderHook( () => useGenerateModule( 'terms' ) );

		await act( async () => {
			await result.current.generate( { quantity: 2 } );
		} );

		expect( result.current.error ).toBeNull();
		expect( result.current.results ).toEqual(
			expect.objectContaining( { generated: 2, ids: [ 1, 2 ] } )
		);
	} );

	it( 'keeps sending the run ID when a later response omits it', async () => {
		const runId = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 1,
					ids: [ 1 ],
					links: {},
					time: 0.1,
					is_capped: true,
					total: 2,
					run_id: runId,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 1,
					ids: [ 2 ],
					links: {},
					time: 0.1,
					is_capped: false,
					total: 2,
				},
			} )
			.mockResolvedValueOnce( {
				success: true,
				data: { run_id: runId, finished: '2026-12-01T12:00:04.000Z' },
			} );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 2, max: 2 } } );
		} );

		expect( mockApiFetch.mock.calls[ 1 ][ 0 ].data ).toEqual(
			expect.objectContaining( { run_id: runId } )
		);
		expect( mockApiFetch ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'does not finish the run when a batch fails', async () => {
		const runId = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';
		mockApiFetch
			.mockResolvedValueOnce( {
				success: true,
				data: {
					generated: 1,
					ids: [ 1 ],
					links: {},
					time: 0.1,
					is_capped: true,
					total: 2,
					run_id: runId,
				},
			} )
			.mockRejectedValueOnce( new Error( 'Server error' ) );

		const { result } = renderHook( () => useGenerateModule( 'posts' ) );

		await act( async () => {
			await result.current.generate( { qty: { min: 2, max: 2 } } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
		expect(
			mockApiFetch.mock.calls.some(
				( call ) =>
					( call[ 0 ] as { path?: string } ).path ===
					'/fakerpress/v1/runs/finish'
			)
		).toBe( false );
		expect( result.current.error ).toBe( 'Server error' );
		expect( result.current.errorDetails?.runId ).toBe( runId );
	} );
} );
