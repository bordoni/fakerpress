import { useState, useCallback } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { useEraseData } from '../hooks/use-erase-data';
import { PageLayout } from '../components/layout/page-layout';
import { AdminNotice } from '../components/layout/admin-notice';
import { FormField } from '../components/form/form-field';
import { Input } from '../components/ui/input';
import { Button } from '../components/ui/button';
import { Progress } from '../components/ui/progress';
import {
	Select,
	SelectContent,
	SelectItem,
	SelectTrigger,
	SelectValue,
} from '../components/ui/select';
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
	DialogTrigger,
} from '../components/ui/dialog';

/**
 * Posts fields to this page as a traditional form, which is what the PHP view handles.
 *
 * @param fields Field names and values.
 */
function postForm( fields: Record< string, string > ) {
	const form = document.createElement( 'form' );
	form.method = 'POST';
	form.style.display = 'none';

	for ( const [ name, value ] of Object.entries( {
		...fields,
		_wp_http_referer: window.location.href,
	} ) ) {
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		form.appendChild( input );
	}

	document.body.appendChild( form );
	form.submit();
}

interface Notice {
	type: 'success' | 'error';
	message: string;
}

export default function SettingsPage() {
	const { data, requestNonce } = usePageConfig();
	const erasePhrase = ( data.erase_phrase as string ) || 'Let it Go!';
	const capabilities =
		( data.generate_capabilities as
			| { value: string; label: string }[]
			| undefined ) ?? [];
	const savedCapability =
		( data.generate_capability as string ) || 'manage_options';
	const effectiveCapability =
		( data.generate_capability_effective as string ) || savedCapability;

	const [ capability, setCapability ] = useState( savedCapability );
	const [ isSaving, setIsSaving ] = useState( false );

	const hasPixabayKey = data.has_pixabay_key === true;

	const [ apiKey, setApiKey ] = useState( '' );
	const [ phrase, setPhrase ] = useState( '' );
	const [ dialogOpen, setDialogOpen ] = useState( false );
	const [ notice, setNotice ] = useState< Notice | null >( null );
	const { erase, isErasing, progress, error, reset } = useEraseData();

	const phraseMatches =
		phrase.toLowerCase().replace( /!$/, '' ) ===
		erasePhrase.toLowerCase().replace( /!$/, '' );

	const handleDelete = useCallback( async () => {
		setDialogOpen( false );
		setNotice( null );

		const result = await erase();

		if ( ! result ) {
			return;
		}

		if (
			result.deleted < 1 &&
			result.kept < 1 &&
			result.unconfirmed < 1 &&
			result.failed < 1
		) {
			setNotice( {
				type: 'success',
				message: __( 'There was nothing to erase.', 'fakerpress' ),
			} );
			return;
		}

		const sentences: string[] = [];

		if ( result.deleted > 0 ) {
			sentences.push(
				sprintf(
					/* translators: %d: Number of items erased. */
					_n(
						'%d item erased.',
						'%d items erased.',
						result.deleted,
						'fakerpress'
					),
					result.deleted
				)
			);
		}

		if ( result.kept > 0 ) {
			sentences.push(
				sprintf(
					/* translators: %d: Number of items kept because they have comments FakerPress did not create. */
					_n(
						'%d item kept because it has comments FakerPress did not create.',
						'%d items kept because they have comments FakerPress did not create.',
						result.kept,
						'fakerpress'
					),
					result.kept
				)
			);
		}

		if ( result.unconfirmed > 0 ) {
			sentences.push(
				sprintf(
					/* translators: %d: Number of items FakerPress may not have generated. */
					_n(
						'%d item kept because FakerPress may not have generated it.',
						'%d items kept because FakerPress may not have generated them.',
						result.unconfirmed,
						'fakerpress'
					),
					result.unconfirmed
				)
			);
		}

		if ( result.failed > 0 ) {
			sentences.push(
				sprintf(
					/* translators: %d: Number of items that could not be erased. */
					_n(
						'%d item could not be erased.',
						'%d items could not be erased.',
						result.failed,
						'fakerpress'
					),
					result.failed
				)
			);
		}

		setNotice( {
			type: result.failed > 0 ? 'error' : 'success',
			message: sentences.join( ' ' ),
		} );
	}, [ erase ] );

	const dismiss = () => {
		reset();
		setNotice( null );
	};

	const displayedNotice = error
		? { type: 'error' as const, message: error }
		: notice;

	const percent =
		progress && progress.total > 0
			? Math.min(
					100,
					Math.round( ( progress.current / progress.total ) * 100 )
			  )
			: 0;

	const handleSave = useCallback( () => {
		setIsSaving( true );
		postForm( {
			_wpnonce: requestNonce,
			'fakerpress[generate_capability]': capability,
			'fakerpress[actions][save]': '1',
		} );
	}, [ capability, requestNonce ] );

	const handleSaveApiKey = useCallback( () => {
		postForm( {
			_wpnonce: requestNonce,
			'fakerpress[pixabay_api_key]': apiKey.trim(),
			'fakerpress[actions][save_pixabay_key]': '1',
		} );
	}, [ apiKey, requestNonce ] );

	return (
		<PageLayout title={ __( 'Settings', 'fakerpress' ) }>
			{ displayedNotice && (
				<AdminNotice
					type={ displayedNotice.type }
					title={
						displayedNotice.type === 'success'
							? __( 'Success', 'fakerpress' )
							: __( 'Error', 'fakerpress' )
					}
					message={ displayedNotice.message }
					onDismiss={ dismiss }
				/>
			) }

			<FormField
				label={ __( 'Who can generate', 'fakerpress' ) }
				htmlFor="generate_capability"
				description={
					effectiveCapability !== savedCapability
						? sprintf(
								/* translators: %s: Capability name. */
								__(
									'Code on this site overrides this setting: generating currently requires the "%s" capability.',
									'fakerpress'
								),
								effectiveCapability
						  )
						: __(
								'Users need this capability to open the generators and use the REST API, on top of what each generator asks for. Whoever can generate can write any meta on what they generate and look up the posts they can read with the wp_query meta type, so only pick roles you trust.',
								'fakerpress'
						  )
				}
			>
				<div className="fp:flex fp:flex-wrap fp:items-center fp:gap-2">
					<Select
						value={ capability }
						onValueChange={ setCapability }
					>
						<SelectTrigger id="generate_capability">
							<SelectValue />
						</SelectTrigger>
						<SelectContent>
							{ capabilities.map( ( option ) => (
								<SelectItem
									key={ option.value }
									value={ option.value }
								>
									{ option.label } ({ option.value })
								</SelectItem>
							) ) }
						</SelectContent>
					</Select>
					<Button
						onClick={ handleSave }
						disabled={
							isSaving ||
							isErasing ||
							capability === savedCapability
						}
					>
						{ isSaving
							? __( 'Saving…', 'fakerpress' )
							: __( 'Save', 'fakerpress' ) }
					</Button>
				</div>
			</FormField>

			<FormField
				label={ __( 'Pixabay API key', 'fakerpress' ) }
				htmlFor="pixabay_api_key"
				description={ __(
					'Add your free Pixabay API key to enable Pixabay images. Get your key from the Pixabay API documentation after signing in. The saved key stays on the server and is not shown here.',
					'fakerpress'
				) }
			>
				<Input
					id="pixabay_api_key"
					type="password"
					autoComplete="off"
					maxLength={ 200 }
					value={ apiKey }
					onChange={ ( e ) => setApiKey( e.target.value ) }
					placeholder={
						hasPixabayKey
							? __(
									'A key is saved. Enter a new key to replace it.',
									'fakerpress'
							  )
							: __( 'Enter your Pixabay API key', 'fakerpress' )
					}
				/>
			</FormField>

			<div className="fp:pt-4">
				<Button
					onClick={ handleSaveApiKey }
					disabled={ ! apiKey.trim() || isSaving || isErasing }
				>
					{ __( 'Save API key', 'fakerpress' ) }
				</Button>
			</div>

			<div className="fp:border-t fp:my-8" />

			<FormField
				label={ __( 'Erase faked data', 'fakerpress' ) }
				htmlFor="erase_phrase"
				description={ __(
					'To erase all data generated type "Let it Go!", please back up your database before you proceed!',
					'fakerpress'
				) }
			>
				<Input
					id="erase_phrase"
					value={ phrase }
					onChange={ ( e ) => setPhrase( e.target.value ) }
					placeholder={ __(
						'The cold never bothered me anyway!',
						'fakerpress'
					) }
				/>
			</FormField>

			<div className="fp:pt-4">
				<Dialog open={ dialogOpen } onOpenChange={ setDialogOpen }>
					<DialogTrigger asChild>
						<Button
							variant="destructive"
							disabled={
								! phraseMatches || isErasing || isSaving
							}
						>
							{ isErasing
								? __( 'Erasing…', 'fakerpress' )
								: __( 'Delete!', 'fakerpress' ) }
						</Button>
					</DialogTrigger>
					<DialogContent>
						<DialogHeader>
							<DialogTitle>
								{ __( 'Confirm Deletion', 'fakerpress' ) }
							</DialogTitle>
							<DialogDescription>
								{ __(
									'This will permanently delete all FakerPress-generated data. This action cannot be undone.',
									'fakerpress'
								) }
							</DialogDescription>
						</DialogHeader>
						<DialogFooter>
							<Button
								variant="outline"
								onClick={ () => setDialogOpen( false ) }
							>
								{ __( 'Cancel', 'fakerpress' ) }
							</Button>
							<Button
								variant="destructive"
								onClick={ handleDelete }
								disabled={ isErasing }
							>
								{ isErasing
									? __( 'Deleting…', 'fakerpress' )
									: __( 'Delete All Data', 'fakerpress' ) }
							</Button>
						</DialogFooter>
					</DialogContent>
				</Dialog>
			</div>

			{ progress && (
				<div
					className="fp:max-w-md fp:pt-4"
					role="status"
					aria-live="polite"
				>
					<div className="fp:flex fp:items-center fp:justify-between fp:pb-2 fp:text-sm">
						<span>
							{ isErasing
								? sprintf(
										/* translators: 1: Items erased so far, 2: Total items to erase. */
										__(
											'Erasing %1$d of %2$d…',
											'fakerpress'
										),
										progress.current,
										progress.total
								  )
								: sprintf(
										/* translators: 1: Items erased, 2: Total items to erase. */
										__(
											'Erased %1$d of %2$d',
											'fakerpress'
										),
										progress.current,
										progress.total
								  ) }
						</span>
						<span className="fp:tabular-nums">{ percent }%</span>
					</div>
					<Progress value={ percent } />
				</div>
			) }
		</PageLayout>
	);
}
