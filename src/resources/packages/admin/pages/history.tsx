import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { PageLayout } from '../components/layout/page-layout';
import { AdminNotice } from '../components/layout/admin-notice';
import { Card, CardContent } from '../components/ui/card';
import { Badge } from '../components/ui/badge';
import { Button } from '../components/ui/button';
import {
	Table,
	TableBody,
	TableCell,
	TableHead,
	TableHeader,
	TableRow,
} from '../components/ui/table';
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
	DialogTrigger,
} from '../components/ui/dialog';
import { useRunHistory } from '../hooks/use-run-history';
import type { GenerationRun } from '../lib/types';

const MODULE_LABELS: Record< string, string > = {
	posts: 'Posts',
	attachments: 'Attachments',
	users: 'Users',
	comments: 'Comments',
	terms: 'Terms',
};

/**
 * Turns a stored ISO date into something readable in the browser's timezone.
 *
 * @param date The ISO date.
 * @return The formatted date, or the original value when it cannot be parsed.
 */
function formatDate( date: string ): string {
	const parsed = new Date( date );

	if ( Number.isNaN( parsed.getTime() ) ) {
		return date;
	}

	return parsed.toLocaleString();
}

export default function HistoryPage() {
	const { runs, isLoading, error, erasingRunId, progress, eraseRun } =
		useRunHistory();

	const [ confirmRun, setConfirmRun ] = useState< GenerationRun | null >(
		null
	);
	const [ result, setResult ] = useState< {
		complete: boolean;
		message: string;
	} | null >( null );

	const handleConfirmErase = async () => {
		if ( ! confirmRun ) {
			return;
		}

		const runId = confirmRun.run_id;
		setConfirmRun( null );
		setResult( null );

		const eraseResult = await eraseRun( runId );

		if ( ! eraseResult ) {
			return;
		}

		setResult( {
			complete: eraseResult.complete,
			message: eraseResult.complete
				? sprintf(
						/* translators: %d: Number of items deleted. */
						__( '%d generated items were deleted.', 'fakerpress' ),
						eraseResult.deleted_total
				  )
				: sprintf(
						/* translators: 1: Number of items deleted, 2: Number of items left. */
						__(
							'%1$d items were deleted, %2$d are still left. Try erasing again.',
							'fakerpress'
						),
						eraseResult.deleted_total,
						eraseResult.remaining
				  ),
		} );
	};

	return (
		<PageLayout title={ __( 'Generation History', 'fakerpress' ) }>
			{ error && (
				<AdminNotice
					type="error"
					title={ __( 'Something went wrong', 'fakerpress' ) }
					message={ error }
				/>
			) }
			{ result && (
				<AdminNotice
					type={ result.complete ? 'success' : 'error' }
					title={ __( 'Run erased', 'fakerpress' ) }
					message={ result.message }
					onDismiss={ () => setResult( null ) }
				/>
			) }

			<Card>
				<CardContent>
					{ isLoading ? (
						<p className="fp:text-muted-foreground">
							{ __( 'Loading generation runs…', 'fakerpress' ) }
						</p>
					) : (
						<>
							<Table>
								<TableHeader>
									<TableRow>
										<TableHead>
											{ __( 'Content', 'fakerpress' ) }
										</TableHead>
										<TableHead>
											{ __( 'Started', 'fakerpress' ) }
										</TableHead>
										<TableHead>
											{ __( 'Items', 'fakerpress' ) }
										</TableHead>
										<TableHead>
											{ __( 'Batches', 'fakerpress' ) }
										</TableHead>
										<TableHead>
											{ __( 'Status', 'fakerpress' ) }
										</TableHead>
										<TableHead>
											<span className="fp:sr-only">
												{ __(
													'Actions',
													'fakerpress'
												) }
											</span>
										</TableHead>
									</TableRow>
								</TableHeader>
								<TableBody>
									{ runs.map( ( run ) => {
										const isActive =
											run.active || ! run.finished;
										const isErasing =
											erasingRunId === run.run_id;

										return (
											<TableRow key={ run.run_id }>
												<TableCell>
													{ MODULE_LABELS[
														run.module
													] ?? run.module }
												</TableCell>
												<TableCell>
													{ formatDate(
														run.started
													) }
												</TableCell>
												<TableCell>
													{ run.items }
												</TableCell>
												<TableCell>
													{ run.batches }
												</TableCell>
												<TableCell>
													<Badge
														variant={
															isActive
																? 'secondary'
																: 'outline'
														}
													>
														{ isActive
															? __(
																	'In progress',
																	'fakerpress'
															  )
															: __(
																	'Finished',
																	'fakerpress'
															  ) }
													</Badge>
												</TableCell>
												<TableCell>
													{ isActive ? (
														<span className="fp:text-xs fp:text-muted-foreground">
															{ __(
																'Wait for this run to finish before erasing it.',
																'fakerpress'
															) }
														</span>
													) : (
														<Dialog
															open={
																confirmRun?.run_id ===
																run.run_id
															}
															onOpenChange={ (
																open: boolean
															) => {
																if ( ! open ) {
																	setConfirmRun(
																		null
																	);
																}
															} }
														>
															<DialogTrigger
																asChild
															>
																<Button
																	variant="destructive"
																	size="sm"
																	disabled={
																		isErasing ||
																		erasingRunId !==
																			null
																	}
																	onClick={ () =>
																		setConfirmRun(
																			run
																		)
																	}
																>
																	{ isErasing
																		? __(
																				'Erasing…',
																				'fakerpress'
																		  )
																		: __(
																				'Erase',
																				'fakerpress'
																		  ) }
																</Button>
															</DialogTrigger>
															<DialogContent>
																<DialogHeader>
																	<DialogTitle>
																		{ __(
																			'Erase this run?',
																			'fakerpress'
																		) }
																	</DialogTitle>
																	<DialogDescription>
																		{ sprintf(
																			/* translators: 1: Number of items, 2: Content type label. */
																			__(
																				'This permanently deletes the %1$d %2$s created in this run. Other runs keep their items.',
																				'fakerpress'
																			),
																			run.items,
																			MODULE_LABELS[
																				run
																					.module
																			] ??
																				run.module
																		) }
																	</DialogDescription>
																</DialogHeader>
																<DialogFooter>
																	<Button
																		variant="outline"
																		onClick={ () =>
																			setConfirmRun(
																				null
																			)
																		}
																	>
																		{ __(
																			'Cancel',
																			'fakerpress'
																		) }
																	</Button>
																	<Button
																		variant="destructive"
																		onClick={
																			handleConfirmErase
																		}
																	>
																		{ __(
																			'Delete run items',
																			'fakerpress'
																		) }
																	</Button>
																</DialogFooter>
															</DialogContent>
														</Dialog>
													) }
												</TableCell>
											</TableRow>
										);
									} ) }
								</TableBody>
							</Table>

							{ runs.length === 0 && (
								<p className="fp:py-6 fp:text-muted-foreground">
									{ __(
										'No generation runs yet. Create some items with FakerPress and they will show up here.',
										'fakerpress'
									) }
								</p>
							) }
						</>
					) }

					{ progress && (
						<p
							className="fp:pt-4 fp:text-muted-foreground"
							data-testid="erase-progress"
						>
							{ sprintf(
								/* translators: 1: Number of items deleted, 2: Number of items left. */
								__(
									'%1$d items deleted, %2$d left to go…',
									'fakerpress'
								),
								progress.deleted,
								progress.remaining
							) }
						</p>
					) }

					<p className="fp:pt-4 fp:text-sm fp:text-muted-foreground">
						{ __(
							'Only items generated after run tracking was added belong to a run. Older FakerPress items can still be removed with "Erase faked data" on the Settings page, along with everything else.',
							'fakerpress'
						) }
					</p>
				</CardContent>
			</Card>
		</PageLayout>
	);
}
