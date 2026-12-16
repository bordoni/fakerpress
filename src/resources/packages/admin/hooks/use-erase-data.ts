import { useCallback, useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { EraseBatchResult, EraseCursor, EraseStatus } from '../lib/types';

/**
 * Number of items erased per request. The endpoint caps it at 500.
 */
const BATCH_SIZE = 100;

/**
 * Requests allowed on top of one per batch of the first total, so a broken response
 * cannot loop forever while a large run still has room to finish.
 */
const EXTRA_REQUESTS = 10000;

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

		let deleted = 0;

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
			const failedIds = new Set< string >();
			let next: EraseCursor | null = null;

			setProgress( { current: 0, total } );

			let done = false;
			let requests = 0;
			const maxRequests =
				Math.ceil( total / BATCH_SIZE ) + EXTRA_REQUESTS;

			while ( ! done ) {
				if ( ++requests > maxRequests ) {
					throw new Error(
						__(
							'Erase stopped after too many requests.',
							'fakerpress'
						)
					);
				}

				const data: {
					force: true;
					batch_size: number;
					next_module?: string;
					next_offset?: number;
				} = { force: true, batch_size: BATCH_SIZE };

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

				if (
					! result ||
					typeof result.done !== 'boolean' ||
					typeof result.deleted !== 'number' ||
					! Array.isArray( result.batch ) ||
					! (
						result.next === null ||
						( typeof result.next?.module === 'string' &&
							Number.isInteger( result.next?.offset ) &&
							result.next.offset >= 0 )
					)
				) {
					throw new Error(
						__(
							'Unexpected response from the erase endpoint.',
							'fakerpress'
						)
					);
				}

				deleted += result.deleted ?? 0;

				// Later requests can walk past the same items again, so count unique IDs
				// instead of adding the per-request numbers up.
				( result.batch ?? [] ).forEach( ( line ) => {
					(
						[
							[ line.kept_ids, keptIds ],
							[ line.unconfirmed_ids, unconfirmedIds ],
							[ line.failed_ids, failedIds ],
						] as const
					 ).forEach( ( [ ids, seen ] ) =>
						( ids ?? [] ).forEach( ( id ) =>
							seen.add( `${ line.type }:${ id }` )
						)
					);
				} );

				next = result.next ?? null;
				done = result.done;

				// The total only drives the bar: a replacement module may count fewer items than it walks.
				setProgress( {
					current: deleted,
					total: Math.max(
						total,
						deleted +
							keptIds.size +
							unconfirmedIds.size +
							failedIds.size
					),
				} );
			}

			return {
				deleted,
				kept: keptIds.size,
				unconfirmed: unconfirmedIds.size,
				failed: failedIds.size,
			};
		} catch ( err: unknown ) {
			setProgress( null );
			// What earlier batches erased is gone for good, so say so next to the error.
			setError(
				deleted > 0
					? `${ describeError( err ) } ${ sprintf(
							/* translators: %d: Number of items erased before the error. */
							_n(
								'%d item was erased before it stopped.',
								'%d items were erased before it stopped.',
								deleted,
								'fakerpress'
							),
							deleted
					  ) }`
					: describeError( err )
			);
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
