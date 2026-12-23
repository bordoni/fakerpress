import { useCallback, useEffect, useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import type { RunContents, RunKept, RunUndoBatch } from '../lib/types';

export interface UndoResult {
	deleted: number;
	kept: RunKept[];
	/** Why the undo stopped before the end, or null when it went through the whole run. */
	error: string | null;
}

interface UseRunReturn {
	/** What the run has on the site, or null while that is not known. */
	contents: RunContents | null;
	refresh: () => Promise< void >;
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
	// The run on screen: an answer about an earlier one is dropped.
	const current = useRef( runId );

	const refresh = useCallback( async () => {
		if ( ! runId ) {
			return;
		}

		try {
			const response = await apiFetch< { data: RunContents } >( {
				path: `/fakerpress/v1/runs/items?run_id=${ runId }`,
			} );

			if ( current.current === runId && response?.data ) {
				setContents( response.data );
			}
		} catch {
			// Without an answer there is nothing to link to or undo; the result itself still shows.
		}
	}, [ runId ] );

	useEffect( () => {
		current.current = runId;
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

				for ( const count of Object.values( batch.deleted ) ) {
					deleted += count;
				}
				for ( const line of batch.kept ) {
					const key = `${ line.type }|${ line.reason }`;
					const seen = kept.get( key )?.ids ?? [];
					kept.set( key, { ...line, ids: [ ...seen, ...line.ids ] } );
					keptCount += line.ids.length;
				}

				next = batch.done ? null : batch.next;
				setProgress( {
					current: deleted + keptCount,
					total: Math.max( total, deleted + keptCount ),
				} );
			} while ( next );
		} catch ( err: unknown ) {
			const message = ( err as { message?: unknown } | null )?.message;
			error =
				typeof message === 'string' && message
					? message
					: __( 'The run could not be undone.', 'fakerpress' );
		}

		// What is left can be looked at, and undone again once nothing needs it.
		await refresh();
		setProgress( null );
		setResult( { deleted, kept: [ ...kept.values() ], error } );
	}, [ runId, contents, refresh ] );

	return { contents, refresh, undo, progress, result };
}
