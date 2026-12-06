import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import apiFetch from '@wordpress/api-fetch';
import type {
	GenerationPreset,
	PresetListPayload,
	PresetModule,
	PresetSavePayload,
} from '../lib/types';

interface UseGenerationPresetsReturn {
	presets: GenerationPreset[];
	active: GenerationPreset | null;
	isLoading: boolean;
	isSaving: boolean;
	isDeleting: boolean;
	error: string | null;
	load: ( id: string ) => void;
	/** Resolves true when the preset was saved, false when the server rejected it. */
	save: (
		name: string,
		settings: Record< string, unknown >
	) => Promise< boolean >;
	/** Resolves true when the preset was deleted, false when the server rejected it. */
	remove: () => Promise< boolean >;
	dismissError: () => void;
	clearActive: () => void;
}

/**
 * Reads the payload out of a REST response, whether or not it was wrapped in the
 * `{ success, data }` envelope the endpoints send.
 *
 * @param body     The raw apiFetch response.
 * @param fallback Value to use when the response has no usable payload.
 * @return The payload, or the fallback.
 */
function unwrap< T >( body: unknown, fallback: T ): T {
	if ( ! body || typeof body !== 'object' ) {
		return fallback;
	}

	const envelope = body as { data?: unknown };
	if ( envelope.data && typeof envelope.data === 'object' ) {
		return envelope.data as T;
	}

	return body as T;
}

/**
 * Reads the error message out of whatever apiFetch rejected with.
 *
 * @param err The rejection value.
 * @return The error message.
 */
function errorMessage( err: unknown ): string {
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
 * Hook that manages the current user's named generation presets for one module.
 *
 * Lists presets from `/fakerpress/v1/presets/{module}`, saves the current form
 * values with POST, and deletes a preset with DELETE. Nothing here generates
 * content; `load` only hands the stored settings back to the caller so it can
 * put them into its form.
 *
 * @param module The module presets belong to.
 * @return Preset state and controls.
 */
export function useGenerationPresets(
	module: PresetModule
): UseGenerationPresetsReturn {
	const [ presets, setPresets ] = useState< GenerationPreset[] >( [] );
	const [ activeId, setActiveId ] = useState< string | null >( null );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ isDeleting, setIsDeleting ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );

	const basePath = `/fakerpress/v1/presets/${ module }`;
	// Tracks the latest list request so a slow response for an earlier module
	// (after React unmounts/remounts) can never replace newer state.
	const requestIdRef = useRef( 0 );

	const refresh = useCallback( async () => {
		setIsLoading( true );
		setError( null );
		const requestId = ++requestIdRef.current;

		try {
			const body = await apiFetch<
				PresetListPayload | { data: PresetListPayload }
			>( {
				path: basePath,
				method: 'GET',
			} );

			const payload = unwrap< PresetListPayload >( body, {
				presets: [],
			} );

			if ( requestId === requestIdRef.current ) {
				setPresets( payload.presets ?? [] );
			}
		} catch ( err: unknown ) {
			if ( requestId === requestIdRef.current ) {
				setError( errorMessage( err ) );
			}
		} finally {
			if ( requestId === requestIdRef.current ) {
				setIsLoading( false );
			}
		}
	}, [ basePath ] );

	useEffect( () => {
		refresh();
	}, [ refresh ] );

	const active = useMemo(
		() => presets.find( ( p ) => p.id === activeId ) ?? null,
		[ presets, activeId ]
	);

	const load = useCallback( ( id: string ) => {
		setActiveId( id );
	}, [] );

	const save = useCallback(
		async ( name: string, settings: Record< string, unknown > ) => {
			setIsSaving( true );
			setError( null );
			const trimmed = name.trim();

			// Only update when the name still matches the active preset. A name
			// change means the user is saving a new preset.
			const updating =
				active && active.name.toLowerCase() === trimmed.toLowerCase();

			try {
				const body = await apiFetch<
					PresetSavePayload | { data: PresetSavePayload }
				>( {
					path: basePath,
					method: 'POST',
					data: {
						...( updating ? { id: active.id } : {} ),
						name: trimmed,
						settings,
					},
				} );

				const payload = unwrap< PresetSavePayload | null >(
					body,
					null
				);

				if ( payload?.preset ) {
					setActiveId( payload.preset.id );
				}
				await refresh();
				return true;
			} catch ( err: unknown ) {
				setError( errorMessage( err ) );
				return false;
			} finally {
				setIsSaving( false );
			}
		},
		[ basePath, active, refresh ]
	);

	const remove = useCallback( async (): Promise< boolean > => {
		if ( ! active ) {
			return false;
		}

		setIsDeleting( true );
		setError( null );

		try {
			await apiFetch( {
				path: `${ basePath }/${ active.id }`,
				method: 'DELETE',
			} );
			setActiveId( null );
			await refresh();
			return true;
		} catch ( err: unknown ) {
			setError( errorMessage( err ) );
			return false;
		} finally {
			setIsDeleting( false );
		}
	}, [ basePath, active, refresh ] );

	return {
		presets,
		active,
		isLoading,
		isSaving,
		isDeleting,
		error,
		load,
		save,
		remove,
		dismissError: () => setError( null ),
		clearActive: () => setActiveId( null ),
	};
}
