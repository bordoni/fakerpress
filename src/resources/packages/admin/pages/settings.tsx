import { useState, useCallback } from 'react';
import { __ } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { PageLayout } from '../components/layout/page-layout';
import { AdminNotice } from '../components/layout/admin-notice';
import { FormField } from '../components/form/form-field';
import { Input } from '../components/ui/input';
import { Button } from '../components/ui/button';
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
	DialogTrigger,
} from '../components/ui/dialog';

export default function SettingsPage() {
	const { data, requestNonce } = usePageConfig();
	const erasePhrase = ( data.erase_phrase as string ) || 'Let it Go!';
	const hasPixabayKey = data.has_pixabay_key === true;

	const [ apiKey, setApiKey ] = useState( '' );
	const [ phrase, setPhrase ] = useState( '' );
	const [ dialogOpen, setDialogOpen ] = useState( false );
	const [ status, setStatus ] = useState< {
		type: 'success' | 'error';
		message: string;
	} | null >( null );
	const [ isSubmitting, setIsSubmitting ] = useState( false );

	const phraseMatches =
		phrase.toLowerCase().replace( /!$/, '' ) ===
		erasePhrase.toLowerCase().replace( /!$/, '' );

	const submitSettings = useCallback(
		( fields: Record< string, string > ) => {
			// These requests use the legacy POST handler, which expects a real form submission.
			const form = document.createElement( 'form' );
			form.method = 'POST';
			form.style.display = 'none';

			const addField = ( name: string, value: string ) => {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = name;
				input.value = value;
				form.appendChild( input );
			};

			addField( '_wpnonce', requestNonce );
			addField( '_wp_http_referer', window.location.href );
			Object.entries( fields ).forEach( ( [ name, value ] ) =>
				addField( name, value )
			);

			document.body.appendChild( form );
			form.submit();
		},
		[ requestNonce ]
	);

	const handleSaveApiKey = useCallback( () => {
		setStatus( null );

		try {
			submitSettings( {
				'fakerpress[pixabay_api_key]': apiKey.trim(),
				'fakerpress[actions][save_pixabay_key]': '1',
			} );
		} catch {
			setStatus( {
				type: 'error',
				message: __(
					'Failed to save the API key. Please try again.',
					'fakerpress'
				),
			} );
		}
	}, [ apiKey, submitSettings ] );

	const handleDelete = useCallback( async () => {
		setIsSubmitting( true );
		setStatus( null );

		try {
			submitSettings( {
				'fakerpress[erase_phrase]': phrase,
				'fakerpress[actions][delete]': '1',
			} );
		} catch {
			setStatus( {
				type: 'error',
				message: __(
					'Failed to delete data. Please try again.',
					'fakerpress'
				),
			} );
			setIsSubmitting( false );
		}
	}, [ phrase, submitSettings ] );

	return (
		<PageLayout title={ __( 'Settings', 'fakerpress' ) }>
			{ status && (
				<AdminNotice
					type={ status.type }
					title={
						status.type === 'success'
							? __( 'Success', 'fakerpress' )
							: __( 'Error', 'fakerpress' )
					}
					message={ status.message }
					onDismiss={ () => setStatus( null ) }
				/>
			) }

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
					disabled={ ! apiKey.trim() }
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
							disabled={ ! phraseMatches }
						>
							{ __( 'Delete!', 'fakerpress' ) }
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
								disabled={ isSubmitting }
							>
								{ isSubmitting
									? __( 'Deleting…', 'fakerpress' )
									: __( 'Delete All Data', 'fakerpress' ) }
							</Button>
						</DialogFooter>
					</DialogContent>
				</Dialog>
			</div>
		</PageLayout>
	);
}
