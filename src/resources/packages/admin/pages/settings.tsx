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
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
	DialogTrigger,
} from '../components/ui/dialog';

interface Notice {
	type: 'success' | 'error';
	message: string;
}

export default function SettingsPage() {
	const { data } = usePageConfig();
	const erasePhrase = ( data.erase_phrase as string ) || 'Let it Go!';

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

	const percent = progress
		? Math.min(
				100,
				Math.round( ( progress.current / progress.total ) * 100 )
		  )
		: 0;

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
							disabled={ ! phraseMatches || isErasing }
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
