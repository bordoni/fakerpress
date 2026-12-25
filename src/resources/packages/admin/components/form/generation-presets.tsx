import { useCallback, useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Loader2 } from 'lucide-react';
import { useGenerationPresets } from '../../hooks/use-generation-presets';
import { Button } from '../ui/button';
import {
	Select,
	SelectContent,
	SelectItem,
	SelectTrigger,
	SelectValue,
} from '../ui/select';
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
} from '../ui/dialog';
import { Input } from '../ui/input';
import { Label } from '../ui/label';
import { AdminNotice } from '../layout/admin-notice';
import type { PresetModule } from '../../lib/types';

/**
 * Sentinel Select value for "no preset chosen", since Radix Select treats an
 * empty string as an invalid item value.
 */
const NONE_VALUE = '__none__';

interface GenerationPresetsProps {
	/** Module presets belong to. */
	module: PresetModule;
	/** Returns the current form values to store when saving a preset. */
	getValues: () => Record< string, unknown >;
	/** Applies a preset's stored settings to the form. Must not generate anything. */
	onLoad: ( settings: Record< string, unknown > ) => void;
	/** Disable all preset controls, e.g. while the form is generating. */
	disabled?: boolean;
}

/**
 * Preset toolbar shared by every generation page.
 *
 * A dropdown listing the current user's presets for this module, plus Save and
 * Delete controls. Picking a preset hands its settings to `onLoad`; Save opens a
 * name dialog (pre-filled to the active preset's name, so saving without renaming
 * updates the preset) and Delete asks for confirmation. Saving never generates
 * content; only the existing Generate submit does that. Controls are disabled
 * while the form is generating so a preset cannot replace cleared state mid-run.
 *
 * @param props           Component props.
 * @param props.module
 * @param props.getValues
 * @param props.onLoad
 * @param props.disabled
 */
export function GenerationPresets( {
	module,
	getValues,
	onLoad,
	disabled = false,
}: GenerationPresetsProps ) {
	const {
		presets,
		active,
		isLoading,
		isSaving,
		isDeleting,
		error,
		load,
		save,
		remove,
		dismissError,
		clearActive,
	} = useGenerationPresets( module );

	const [ saveOpen, setSaveOpen ] = useState( false );
	const [ deleteOpen, setDeleteOpen ] = useState( false );
	const [ name, setName ] = useState( '' );
	const [ notice, setNotice ] = useState< string | null >( null );

	// Re-seed the name field each time the save dialog opens so it tracks the active preset.
	useEffect( () => {
		if ( saveOpen ) {
			setName( active?.name ?? '' );
		}
	}, [ saveOpen, active ] );

	const handleSelect = useCallback(
		( value: string ) => {
			if ( disabled ) {
				return;
			}

			if ( value === NONE_VALUE ) {
				clearActive();
				return;
			}

			const preset = presets.find( ( p ) => p.id === value );
			if ( ! preset ) {
				return;
			}

			load( preset.id );
			onLoad( preset.settings );
			setNotice(
				/* translators: %s: Name of the loaded preset. */
				`${ __( 'Loaded preset', 'fakerpress' ) } "${ preset.name }".`
			);
		},
		[ disabled, presets, load, onLoad, clearActive ]
	);

	const handleSave = useCallback( async () => {
		if ( disabled ) {
			return;
		}

		const trimmed = name.trim();
		if ( ! trimmed ) {
			return;
		}

		// Keep the dialog open on failure so the entered name stays put for a retry.
		const saved = await save( trimmed, getValues() );
		if ( saved ) {
			setSaveOpen( false );
			setNotice( null );
		}
	}, [ disabled, name, save, getValues ] );

	const handleDelete = useCallback( async () => {
		if ( disabled ) {
			return;
		}

		const deleted = await remove();
		if ( deleted ) {
			setDeleteOpen( false );
			setNotice( null );
		}
	}, [ disabled, remove ] );

	return (
		<div className="fp:pt-4">
			<div className="fp:flex fp:flex-wrap fp:items-center fp:gap-2">
				<Label
					htmlFor={ `preset-${ module }` }
					className="fp:font-medium"
				>
					{ __( 'Saved presets', 'fakerpress' ) }
				</Label>

				<Select
					value={ active ? active.id : NONE_VALUE }
					onValueChange={ handleSelect }
					disabled={ disabled || isLoading || isSaving || isDeleting }
				>
					<SelectTrigger
						id={ `preset-${ module }` }
						className="fp:w-56"
						aria-label={ __( 'Select a preset', 'fakerpress' ) }
					>
						<SelectValue />
					</SelectTrigger>
					<SelectContent>
						<SelectItem value={ NONE_VALUE }>
							{ __( 'Choose a preset…', 'fakerpress' ) }
						</SelectItem>
						{ presets.map( ( preset ) => (
							<SelectItem key={ preset.id } value={ preset.id }>
								{ preset.name }
							</SelectItem>
						) ) }
					</SelectContent>
				</Select>

				<Button
					type="button"
					variant="outline"
					onClick={ () => setSaveOpen( true ) }
					disabled={ disabled || isSaving || isDeleting }
				>
					{ isSaving ? (
						<Loader2 className="fp:animate-spin" />
					) : null }
					{ active
						? __( 'Save to preset…', 'fakerpress' )
						: __( 'Save preset…', 'fakerpress' ) }
				</Button>

				{ active && (
					<Button
						type="button"
						variant="destructive"
						onClick={ () => setDeleteOpen( true ) }
						disabled={ disabled || isDeleting }
					>
						{ isDeleting ? (
							<Loader2 className="fp:animate-spin" />
						) : null }
						{ __( 'Delete preset', 'fakerpress' ) }
					</Button>
				) }
			</div>

			{ error && (
				<AdminNotice
					type="error"
					title={ __( 'Preset error', 'fakerpress' ) }
					message={ error }
					onDismiss={ dismissError }
				/>
			) }

			{ notice && ! error && (
				<p className="fp:mt-2 fp:text-sm fp:text-muted-foreground">
					{ notice }
				</p>
			) }

			<Dialog open={ saveOpen } onOpenChange={ setSaveOpen }>
				<DialogContent>
					<DialogHeader>
						<DialogTitle>
							{ __( 'Save preset', 'fakerpress' ) }
						</DialogTitle>
						<DialogDescription>
							{ __(
								'Give this configuration a name. Saving with the same name updates the preset. Saving does not generate anything.',
								'fakerpress'
							) }
						</DialogDescription>
					</DialogHeader>

					<div className="fp:grid fp:gap-2">
						<Label htmlFor="preset-name">
							{ __( 'Preset name', 'fakerpress' ) }
						</Label>
						<Input
							id="preset-name"
							value={ name }
							onChange={ ( e ) => setName( e.target.value ) }
							placeholder={ __(
								'e.g. Seed content for QA',
								'fakerpress'
							) }
							maxLength={ 100 }
						/>
					</div>

					<DialogFooter>
						<Button
							variant="outline"
							onClick={ () => setSaveOpen( false ) }
							disabled={ disabled }
						>
							{ __( 'Cancel', 'fakerpress' ) }
						</Button>
						<Button
							onClick={ handleSave }
							disabled={ disabled || ! name.trim() || isSaving }
						>
							{ isSaving
								? __( 'Saving…', 'fakerpress' )
								: __( 'Save preset', 'fakerpress' ) }
						</Button>
					</DialogFooter>
				</DialogContent>
			</Dialog>

			<Dialog open={ deleteOpen } onOpenChange={ setDeleteOpen }>
				<DialogContent>
					<DialogHeader>
						<DialogTitle>
							{ __( 'Delete preset', 'fakerpress' ) }
						</DialogTitle>
						<DialogDescription>
							{ __(
								'This deletes the saved configuration only. It does not delete any generated content.',
								'fakerpress'
							) }
						</DialogDescription>
					</DialogHeader>

					<DialogFooter>
						<Button
							variant="outline"
							onClick={ () => setDeleteOpen( false ) }
							disabled={ disabled }
						>
							{ __( 'Cancel', 'fakerpress' ) }
						</Button>
						<Button
							variant="destructive"
							onClick={ handleDelete }
							disabled={ disabled || isDeleting }
						>
							{ isDeleting
								? __( 'Deleting…', 'fakerpress' )
								: __( 'Delete preset', 'fakerpress' ) }
						</Button>
					</DialogFooter>
				</DialogContent>
			</Dialog>
		</div>
	);
}
