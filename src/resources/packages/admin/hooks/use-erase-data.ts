import { useCallback, useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import type { EraseBatchResult, EraseCursor, EraseStatus } from '../lib/types';

/**
 * Number of items erased per request. The endpoint caps it at 500.
 */
const BATCH_SIZE = 100;

/**
 * Upper bound on requests for one run, so a broken response cannot loop forever.
 */
const MAX_REQUESTS = 10000;

export interface EraseProgress {
	current: number;
	total: number;
}

export interface EraseResult {
	deleted: number;
	kept: number;
	unconfirmed: number;
	failed: number;
}

interface UseEraseDataReturn {
	erase: () => Promise< EraseResult | null >;
	isErasing: boolean;
	progress: EraseProgress | null;
	error: string | null;
	reset: () => void;
}

/**
 * Reads the message out of whatever api-fetch rejected with.
 *
 * REST errors reject with the parsed body, not an Error.
 *
 * @param err The rejection value.
 * @return A message to show the user.
 */
function describeError( err: unknown ): string {
	if ( err instanceof Error && err.message ) {
		return err.message;
	}

	if ( err && typeof err === 'object' ) {
		const body = err as { message?: unknown };

		if ( typeof body.message === 'string' && body.message ) {
			return body.message;
		}
	}

	return __( 'Failed to erase data. Please try again.', 'fakerpress' );
}

/**
 * Hook that erases the content FakerPress generated, one batch per request.
 *
 * Reads the totals from /fakerpress/v1/erase/status, then posts to /fakerpress/v1/erase
 * until the endpoint reports done, and tracks progress along the way.
 *
 * @return Erase controls and state.
 */
export function useEraseData(): UseEraseDataReturn {
	const [ isErasing, setIsErasing ] = useState( false );
	const [ progress, setProgress ] = useState< EraseProgress | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const running = useRef( false );

	const reset = useCallback( () => {
		setIsErasing( false );
		setProgress( null );
		setError( null );
	}, [] );

	const erase = useCallback( async (): Promise< EraseResult | null > => {
		if ( running.current ) {
			return null;
		}

		running.current = true;
		setIsErasing( true );
		setError( null );
		setProgress( null );

		try {
			const status = await apiFetch< { data: EraseStatus } >( {
				path: '/fakerpress/v1/erase/status',
				method: 'GET',
			} );

			const total = status.data?.total;

			if (
				typeof total !== 'number' ||
				! Number.isInteger( total ) ||
				total < 0
			) {
				throw new Error(
					__(
						'Unexpected response from the erase endpoint.',
						'fakerpress'
					)
				);
			}

			// Keyed by type and ID: a post and a user can share an ID.
			const keptIds = new Set< string >();
			const unconfirmedIds = new Set< string >();
			let deleted = 0;
			let next: EraseCursor | null = null;

			if ( total < 1 ) {
				return { deleted, kept: 0, unconfirmed: 0, failed: 0 };
			}

			setProgress( { current: 0, total } );

			let done = false;
			let requests = 0;

			while ( ! done ) {
				if ( ++requests > MAX_REQUESTS ) {
					throw new Error(
						__(
							'Erase stopped after too many requests.',
							'fakerpress'
						)
					);
				}

				const data: {
					batch_size: number;
					next_module?: string;
					next_offset?: number;
				} = { batch_size: BATCH_SIZE };

				if ( next ) {
					data.next_module = next.module;
					data.next_offset = next.offset;
				}

				const batch = await apiFetch< { data: EraseBatchResult } >( {
					path: '/fakerpress/v1/erase',
					method: 'POST',
					data,
				} );

				const result = batch.data;

				if ( ! result || typeof result.done !== 'boolean' ) {
					throw new Error(
						__(
							'Unexpected response from the erase endpoint.',
							'fakerpress'
						)
					);
				}

				deleted += result.deleted ?? 0;

				// A resumed run sees the same kept items again, so count unique IDs
				// instead of adding the per-request numbers up.
				( result.batch ?? [] ).forEach( ( line ) => {
					( line.kept_ids ?? [] ).forEach( ( id ) =>
						keptIds.add( `${ line.type }:${ id }` )
					);
					( line.unconfirmed_ids ?? [] ).forEach( ( id ) =>
						unconfirmedIds.add( `${ line.type }:${ id }` )
					);
				} );

				next = result.next ?? null;
				done = result.done;

				setProgress( { current: Math.min( total, deleted ), total } );
			}

			const kept = keptIds.size;
			const unconfirmed = unconfirmedIds.size;

			let remaining = Math.max( 0, total - deleted );

			// Another admin may have erased some items meanwhile, so ask for the real
			// remaining count instead of inferring it from the first total.
			try {
				const recount = await apiFetch< { data: EraseStatus } >( {
					path: '/fakerpress/v1/erase/status',
					method: 'GET',
				} );

				remaining = recount.data?.total ?? remaining;
			} catch {
				// Keep the inferred count when the recount cannot be read.
			}

			// Items kept on purpose are still counted by the status endpoint, so they are
			// not failures. Anything else left over could not be erased.
			return {
				deleted,
				kept,
				unconfirmed,
				failed: Math.max( 0, remaining - kept - unconfirmed ),
			};
		} catch ( err: unknown ) {
			setProgress( null );
			setError( describeError( err ) );
			return null;
		} finally {
			running.current = false;
			setIsErasing( false );
		}
	}, [] );

	return {
		erase,
		isErasing,
		progress,
		error,
		reset,
	};
}
