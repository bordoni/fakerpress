import { useState, useCallback, useEffect } from 'react';
import apiFetch from '@wordpress/api-fetch';
import type { EraseRunResult, GenerationRun } from '../lib/types';

interface UseRunHistoryReturn {
	runs: GenerationRun[];
	isLoading: boolean;
	error: string | null;
	erasingRunId: string | null;
	progress: { deleted: number; remaining: number } | null;
	loadRuns: () => Promise< void >;
	eraseRun: ( runId: string ) => Promise< EraseRunResult | null >;
}

/**
 * How many items of each content type one erase request deletes.
 */
const ERASE_BATCH_SIZE = 20;

/**
 * Upper bound on erase requests, so a run that never shrinks cannot loop forever.
 */
const MAX_ERASE_REQUESTS = 1000;

/**
 * Reads the message out of whatever api-fetch rejected with.
 *
 * REST errors reject with the parsed body (`{ code, message }`), not an Error.
 *
 * @param err The rejection value.
 * @return A message for the user.
 */
function describeError( err: unknown ): string {
	if ( err instanceof Error ) {
		return err.message;
	}

	if ( err && typeof err === 'object' ) {
		const body = err as { message?: unknown };

		if ( typeof body.message === 'string' && body.message ) {
			return body.message;
		}
	}

	return 'An unknown error occurred.';
}

/**
 * Loads the generation run history and erases one run in bounded batches.
 *
 * The history is loaded once on mount. Erasing repeats the delete request while the server reports items
 * left, so no single request has to delete a large run.
 *
 * @return The run history, loading and erase state, and the two actions.
 */
export function useRunHistory(): UseRunHistoryReturn {
	const [ runs, setRuns ] = useState< GenerationRun[] >( [] );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ error, setError ] = useState< string | null >( null );
	const [ erasingRunId, setErasingRunId ] = useState< string | null >( null );
	const [ progress, setProgress ] = useState< {
		deleted: number;
		remaining: number;
	} | null >( null );

	const loadRuns = useCallback( async () => {
		setIsLoading( true );
		setError( null );

		try {
			const body = await apiFetch< {
				data?: { runs?: GenerationRun[] };
				runs?: GenerationRun[];
			} >( {
				path: '/fakerpress/v1/runs',
				method: 'GET',
			} );

			const entries =
				'data' in body && body.data ? body.data.runs : body.runs;
			setRuns( entries ?? [] );
		} catch ( err: unknown ) {
			setError( describeError( err ) );
		} finally {
			setIsLoading( false );
		}
	}, [] );

	const eraseRun = useCallback(
		async ( runId: string ): Promise< EraseRunResult | null > => {
			setErasingRunId( runId );
			setError( null );
			setProgress( { deleted: 0, remaining: 0 } );

			let totalDeleted = 0;
			let remaining = 0;

			try {
				for (
					let attempt = 0;
					attempt < MAX_ERASE_REQUESTS;
					attempt++
				) {
					const body = await apiFetch<
						{ data?: EraseRunResult } | EraseRunResult
					>( {
						path: `/fakerpress/v1/runs/erase/${ runId }?batch_size=${ ERASE_BATCH_SIZE }`,
						method: 'DELETE',
					} );

					const result =
						'data' in body && body.data
							? body.data
							: ( body as EraseRunResult );

					const previousRemaining = remaining;
					totalDeleted += result.deleted_total ?? 0;
					remaining = result.remaining ?? 0;

					setProgress( { deleted: totalDeleted, remaining } );

					if ( result.complete || remaining === 0 ) {
						break;
					}

					// A batch that removed nothing would repeat forever.
					if ( remaining >= previousRemaining && attempt > 0 ) {
						break;
					}
				}

				if ( remaining > 0 ) {
					setError(
						'Some items could not be deleted. Try again in a moment.'
					);
				} else {
					// Only a fully erased run leaves the list; a partial one stays so it can be retried.
					setRuns( ( current ) =>
						current.filter( ( run ) => run.run_id !== runId )
					);
				}

				return {
					run_id: runId,
					deleted: {},
					deleted_total: totalDeleted,
					remaining,
					complete: remaining === 0,
				};
			} catch ( err: unknown ) {
				setError( describeError( err ) );

				return null;
			} finally {
				setErasingRunId( null );
				setProgress( null );
			}
		},
		[]
	);

	useEffect( () => {
		void loadRuns();
	}, [ loadRuns ] );

	return {
		runs,
		isLoading,
		error,
		erasingRunId,
		progress,
		loadRuns,
		eraseRun,
	};
}
