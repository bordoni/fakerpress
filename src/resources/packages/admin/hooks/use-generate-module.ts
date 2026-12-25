import { useState, useCallback } from 'react';
import apiFetch from '@wordpress/api-fetch';
import type {
	GenerateBatch,
	GenerateError,
	GenerateItemError,
	GenerateMetaSkipped,
	GenerateResponse,
	GenerateResult,
	GenerateWarning,
	GeneratedItem,
} from '../lib/types';

function getErrorRunId( err: unknown ): string | undefined {
	const runId = ( err as { data?: { run_id?: unknown } } | null )?.data
		?.run_id;
	return typeof runId === 'string' ? runId : undefined;
}

interface UseGenerateModuleReturn {
	generate: ( data: Record< string, unknown > ) => void;
	isGenerating: boolean;
	progress: { current: number; total: number } | null;
	results: GenerateResult | null;
	error: string | null;
	errorDetails: GenerateError | null;
	reset: () => void;
}

/**
 * Reads the message, code and status out of whatever api-fetch rejected with.
 *
 * REST errors reject with the parsed body (`{ code, message, data: { status } }`), not an Error.
 *
 * @param err The rejection value.
 * @return The message, code and status.
 */
function describeError( err: unknown ): {
	message: string;
	code: string | null;
	status: number | null;
} {
	if ( err instanceof Error ) {
		return { message: err.message, code: null, status: null };
	}

	if ( err && typeof err === 'object' ) {
		const body = err as {
			message?: unknown;
			code?: unknown;
			data?: { status?: unknown };
		};
		return {
			message:
				typeof body.message === 'string' && body.message
					? body.message
					: 'An unknown error occurred.',
			code: typeof body.code === 'string' ? body.code : null,
			status:
				typeof body.data?.status === 'number' ? body.data.status : null,
		};
	}

	return { message: 'An unknown error occurred.', code: null, status: null };
}

/**
 * Adds warnings to the ones already collected, once each: every batch of a run repeats the same ones.
 *
 * @param collected Warnings collected so far, by code, field and value.
 * @param warnings  Warnings of one response, or anything else when it has none.
 */
function collectWarnings(
	collected: Map< string, GenerateWarning >,
	warnings: unknown
): void {
	if ( ! Array.isArray( warnings ) ) {
		return;
	}

	warnings.forEach( ( warning: GenerateWarning ) => {
		if ( ! warning || typeof warning.message !== 'string' ) {
			return;
		}
		const key = [
			warning.code,
			warning.data?.field,
			warning.data?.value,
		].join( '|' );
		if ( ! collected.has( key ) ) {
			collected.set( key, warning );
		}
	} );
}

/**
 * Hook that handles the full generate lifecycle for a module.
 *
 * POSTs to /fakerpress/v1/{endpoint}/generate, handles batching
 * when the response indicates `is_capped`, and tracks progress.
 * Keeps every batch's request and raw response for the details view, and the
 * warnings of every batch, once each.
 *
 * @param endpoint The REST endpoint path (e.g., 'terms', 'posts').
 * @return Generate controls and state.
 */
export function useGenerateModule( endpoint: string ): UseGenerateModuleReturn {
	const [ isGenerating, setIsGenerating ] = useState( false );
	const [ progress, setProgress ] = useState< {
		current: number;
		total: number;
	} | null >( null );
	const [ results, setResults ] = useState< GenerateResult | null >( null );
	const [ errorDetails, setErrorDetails ] = useState< GenerateError | null >(
		null
	);

	const reset = useCallback( () => {
		setIsGenerating( false );
		setProgress( null );
		setResults( null );
		setErrorDetails( null );
	}, [] );

	const generate = useCallback(
		async ( data: Record< string, unknown > ) => {
			setIsGenerating( true );
			setErrorDetails( null );
			setResults( null );
			setProgress( null );

			const allIds: number[] = [];
			const allLinks: ( string | number )[] = [];
			const allItems: GeneratedItem[] = [];
			const allErrors: GenerateItemError[] = [];
			const metaSkipped = new Map< string, GenerateMetaSkipped >();
			const allWarnings = new Map< string, GenerateWarning >();
			const batches: GenerateBatch[] = [];
			let listUrl: string | null = null;
			let totalGenerated = 0;
			let totalFailed = 0;
			let totalTime = 0;
			let offset = 0;
			// Set from the first capped batch, so later batches don't re-roll the quantity range.
			let total: number | undefined;
			// Minted by the server on the first batch and sent back on the rest, so every batch joins one run.
			let runId: string | undefined;
			let request: Record< string, unknown > | null = null;

			try {
				let hasMore = true;

				while ( hasMore ) {
					request = {
						...data,
						offset,
						...( total !== undefined ? { total } : {} ),
						...( runId !== undefined ? { run_id: runId } : {} ),
					};
					const body = await apiFetch<
						GenerateResponse | { data: GenerateResponse }
					>( {
						path: `/fakerpress/v1/${ endpoint }/generate`,
						method: 'POST',
						data: request,
					} );
					// The endpoints wrap the batch in `{ success, data, message }`.
					const response =
						'data' in body && body.data
							? body.data
							: ( body as GenerateResponse );

					// The server mints the run ID on the first batch and returns the same one afterwards.
					runId = response.run_id ?? runId;

					totalGenerated += response.generated ?? 0;
					totalFailed += response.failed ?? 0;
					allErrors.push( ...( response.errors ?? [] ) );
					for ( const skipped of response.meta_skipped ?? [] ) {
						const seen = metaSkipped.get( skipped.key );
						metaSkipped.set( skipped.key, {
							...skipped,
							count: skipped.count + ( seen?.count ?? 0 ),
						} );
					}
					collectWarnings( allWarnings, response.warnings );
					totalTime += response.time ?? 0;
					allIds.push( ...( response.ids ?? [] ) );
					// Links arrive as a list; older responses keyed them by index, which made batches overwrite each other.
					allLinks.push( ...Object.values( response.links ?? {} ) );
					allItems.push( ...( response.items ?? [] ) );
					listUrl = listUrl ?? response.list_url ?? null;
					batches.push( {
						generated: response.generated ?? 0,
						time: response.time ?? 0,
						request,
						response: body,
					} );

					// Failed items count as done, or a batch where everything fails would repeat forever;
					// a batch that reports neither stops the run for the same reason.
					const attempted = totalGenerated + totalFailed;
					const batchAttempted =
						( response.generated ?? 0 ) + ( response.failed ?? 0 );
					if (
						response.is_capped &&
						response.total > attempted &&
						batchAttempted > 0
					) {
						total = response.total;
						offset = attempted;
						setProgress( {
							current: attempted,
							total: response.total,
						} );
					} else {
						hasMore = false;
					}
				}

				// Close the run now that every batch was sent. A failure here only leaves the run
				// open in the index, so it must not turn a finished generation into an error.
				// Not awaited either, so a slow finish does not hold the results back.
				if ( runId ) {
					apiFetch( {
						path: '/fakerpress/v1/runs/finish',
						method: 'POST',
						data: { run_id: runId },
					} ).catch( () => {
						// The items are already saved; only the run entry stays open.
					} );
				}

				setResults( {
					generated: totalGenerated,
					failed: totalFailed,
					errors: allErrors,
					metaSkipped: [ ...metaSkipped.values() ],
					warnings: [ ...allWarnings.values() ],
					ids: allIds,
					links: allLinks,
					time: totalTime,
					items: allItems,
					listUrl,
					runId: runId ?? null,
					batches,
					finishedAt: new Date().toISOString(),
				} );
			} catch ( err: unknown ) {
				// A request with nothing left to generate from lists what it left out in the error data.
				collectWarnings(
					allWarnings,
					( err as { data?: { warnings?: unknown } } | null )?.data
						?.warnings
				);
				setErrorDetails( {
					...describeError( err ),
					request,
					response: err instanceof Error ? null : err,
					warnings: [ ...allWarnings.values() ],
					runId: runId ?? getErrorRunId( err ) ?? null,
					saved:
						( err as { data?: { generated?: number } } | null )
							?.data?.generated ?? 0,
					batches,
					finishedAt: new Date().toISOString(),
				} );
			} finally {
				setIsGenerating( false );
				setProgress( null );
			}
		},
		[ endpoint ]
	);

	return {
		generate,
		isGenerating,
		progress,
		results,
		error: errorDetails?.message ?? null,
		errorDetails,
		reset,
	};
}
