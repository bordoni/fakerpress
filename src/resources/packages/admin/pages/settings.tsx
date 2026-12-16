import { useState, useCallback } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { PageLayout } from '../components/layout/page-layout';
import { AdminNotice } from '../components/layout/admin-notice';
import { FormField } from '../components/form/form-field';
import { Input } from '../components/ui/input';
import { Button } from '../components/ui/button';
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

	const handleDelete = useCallback( async () => {
		setIsSubmitting( true );
		setStatus( null );

		try {
			// The PHP handler checks this view's request nonce, not the REST one.
			postForm( {
				_wpnonce: requestNonce,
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
	}, [ phrase, requestNonce ] );

	const handleSave = useCallback( () => {
		setIsSaving( true );
		postForm( {
			_wpnonce: requestNonce,
			'fakerpress[generate_capability]': capability,
			'fakerpress[actions][save]': '1',
		} );
	}, [ capability, requestNonce ] );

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
						disabled={ isSaving || capability === savedCapability }
					>
						{ isSaving
							? __( 'Saving…', 'fakerpress' )
							: __( 'Save', 'fakerpress' ) }
					</Button>
				</div>
			</FormField>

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
