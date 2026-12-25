import { useCallback, useEffect, useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import type { RunContents, RunKept, RunUndoBatch } from '../lib/types';

export interface UndoResult {
	deleted: number;
	kept: RunKept[];
	error: string | null;
}

interface UseRunReturn {
	contents: RunContents | null;
	/** Asks again what the run has, and tells whether that worked. Null when a later request took over. */
	refresh: () => Promise< boolean | null >;
	undo: () => Promise< void >;
	progress: { current: number; total: number } | null;
	result: UndoResult | null;
}

/**
 * Hook that tells what a run has on the site and undoes it, one batch per request.
 *
 * @param runId The run ID, or null when there is no run to show.
 * @return What the run has, and the undo controls and state.
 */
export function useRun( runId: string | null ): UseRunReturn {
	const [ contents, setContents ] = useState< RunContents | null >( null );
	const [ progress, setProgress ] =
		useState< UseRunReturn[ 'progress' ] >( null );
	const [ result, setResult ] = useState< UndoResult | null >( null );
	const lastRequest = useRef( 0 );

	const refresh = useCallback( async () => {
		const request = ++lastRequest.current;

		if ( ! runId ) {
			return false;
		}

		const response = await apiFetch< { data: RunContents } >( {
			path: `/fakerpress/v1/runs/items?run_id=${ runId }`,
		} ).catch( () => null );

		if ( request !== lastRequest.current ) {
			return null;
		}

		if ( ! response?.data ) {
			return false;
		}

		setContents( response.data );
		return true;
	}, [ runId ] );

	useEffect( () => {
		setContents( null );
		setProgress( null );
		setResult( null );
		refresh();
	}, [ runId, refresh ] );

	const undo = useCallback( async () => {
		const total = contents?.total ?? 0;
		const kept = new Map< string, RunKept >();
		let deleted = 0;
		let keptCount = 0;
		const addBatch = ( batch: Partial< RunUndoBatch > ) => {
			for ( const count of Object.values( batch.deleted ?? {} ) ) {
				deleted += count;
			}
			for ( const line of batch.kept ?? [] ) {
				const key = `${ line.type }|${ line.reason }`;
				const seen = kept.get( key )?.ids ?? [];
				kept.set( key, {
					...line,
					ids: [ ...new Set( [ ...seen, ...line.ids ] ) ],
				} );
			}
			keptCount = [ ...kept.values() ].reduce(
				( sum, line ) => sum + line.ids.length,
				0
			);
		};
		let next: RunUndoBatch[ 'next' ] = null;
		let error: string | null = null;

		setResult( null );
		setProgress( { current: 0, total } );

		try {
			do {
				const response: { data: RunUndoBatch } = await apiFetch( {
					path: '/fakerpress/v1/runs/undo',
					method: 'POST',
					data: {
						run_id: runId,
						force: true,
						...( next
							? { next_type: next.type, next_before: next.before }
							: {} ),
					},
				} );
				const batch = response.data;
				addBatch( batch );

				next = batch.done ? null : batch.next;
				setProgress( {
					current: deleted + keptCount,
					total: Math.max( total, deleted + keptCount ),
				} );
			} while ( next );
		} catch ( err: unknown ) {
			const { message, data } = ( err ?? {} ) as {
				message?: unknown;
				data?: Partial< RunUndoBatch >;
			};
			addBatch( data ?? {} );
			error =
				typeof message === 'string' && message
					? message
					: __( 'The run could not be undone.', 'fakerpress' );
		}

		await refresh();
		setProgress( null );
		setResult( { deleted, kept: [ ...kept.values() ], error } );
	}, [ runId, contents, refresh ] );

	return { contents, refresh, undo, progress, result };
}
