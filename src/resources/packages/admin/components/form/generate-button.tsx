import { useEffect, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AlertTriangle,
	Check,
	ChevronRight,
	Loader2,
	Undo2,
	X,
} from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '../ui/alert';
import { Button } from '../ui/button';
import { cn } from '../../lib/utils';
import {
	countLabel,
	formatDuration,
	generatedHeadline,
	type GenerateModule,
} from '../../lib/generate-labels';
import { useRun } from '../../hooks/use-run';
import { GenerateDetailsDialog } from './generate-details-dialog';
import { RunActions } from './run-actions';
import type { GenerateError, GenerateResult } from '../../lib/types';

interface GenerateButtonProps {
	onClick: () => void;
	isGenerating: boolean;
	progress: { current: number; total: number } | null;
	results: GenerateResult | null;
	error: string | null;
	/** Module the button generates, for the right noun in the result. */
	module?: GenerateModule;
	/** Code, status and raw data of a failed run, shown in the details dialog. */
	errorDetails?: GenerateError | null;
	/** Clears the result or error. */
	onDismiss?: () => void;
}

/**
 * Seconds since generating started, ticking every 100ms while it runs.
 *
 * @param running Whether a generate run is in progress.
 * @return Elapsed seconds, or 0 when idle.
 */
function useElapsed( running: boolean ): number {
	const [ elapsed, setElapsed ] = useState( 0 );

	useEffect( () => {
		if ( ! running ) {
			setElapsed( 0 );
			return;
		}
		const start = Date.now();
		const timer = window.setInterval(
			() => setElapsed( ( Date.now() - start ) / 1000 ),
			100
		);
		return () => window.clearInterval( timer );
	}, [ running ] );

	return elapsed;
}

/**
 * Generate button with its status docked to it: progress while it runs, then what was
 * generated (or what went wrong), a way into the details dialog, links to the WordPress lists of
 * what the run made, and a button that undoes it.
 *
 * On wide screens the status sits to the right of the button as one control; on narrow
 * screens it hangs below the full-width button.
 *
 * What the request asked for and was left out, and what an undo kept, is listed in a notice below, one line each.
 *
 * @param props              Component props.
 * @param props.onClick
 * @param props.isGenerating
 * @param props.progress
 * @param props.results
 * @param props.error
 * @param props.module
 * @param props.errorDetails
 * @param props.onDismiss
 */
export function GenerateButton( {
	onClick,
	isGenerating,
	progress,
	results,
	error,
	module = 'posts',
	errorDetails = null,
	onDismiss,
}: GenerateButtonProps ) {
	const [ detailsOpen, setDetailsOpen ] = useState( false );
	const elapsed = useElapsed( isGenerating );
	const run = useRun(
		( ! isGenerating && ( results?.runId ?? errorDetails?.runId ) ) || null
	);
	const undone = run.progress ? null : run.result;

	const status:
		| 'generating'
		| 'undoing'
		| 'undone'
		| 'success'
		| 'partial'
		| 'error'
		| null = isGenerating
		? 'generating'
		: ( run.progress && 'undoing' ) ||
		  ( undone && ( undone.error ? 'error' : 'undone' ) ) ||
		  ( error && 'error' ) ||
		  ( results &&
				( results.failed > 0 || results.metaSkipped.length > 0
					? 'partial'
					: 'success' ) ) ||
		  null;
	const done = status === 'success' || status === 'partial';

	const busy = status === 'generating' || status === 'undoing';
	const shownProgress = run.progress ?? progress;
	const progressPercent = shownProgress?.total
		? Math.round( ( shownProgress.current / shownProgress.total ) * 100 )
		: 0;
	const thumbnails = ( results?.items ?? [] )
		.filter( ( item ) => item.thumbnail )
		.slice( 0, 3 );
	const partial = errorDetails?.batches.reduce(
		( sum, batch ) => sum + batch.generated,
		0
	);
	const warnings =
		( ! isGenerating && ( results?.warnings ?? errorDetails?.warnings ) ) ||
		[];
	// A run that stopped after generating something was not refused: its warnings are only warnings.
	const refused = status === 'error' && ! partial && ! undone;
	const actionClass = cn(
		'fp:inline-flex fp:shrink-0 fp:cursor-pointer fp:items-center fp:gap-1 fp:rounded-sm fp:border-0 fp:bg-transparent fp:px-1 fp:py-0.5 fp:text-sm fp:font-medium fp:no-underline fp:underline-offset-4 fp:hover:underline fp:focus-visible:ring-2 fp:focus-visible:outline-none',
		( status === 'success' || status === 'undone' ) &&
			'fp:text-emerald-800 fp:hover:text-emerald-900 fp:focus-visible:ring-emerald-700/40',
		status === 'partial' &&
			'fp:text-amber-800 fp:hover:text-amber-900 fp:focus-visible:ring-amber-700/40',
		status === 'error' &&
			'fp:text-red-800 fp:hover:text-red-900 fp:focus-visible:ring-red-700/40'
	);

	return (
		<div className="fp:pt-4">
			<div className="fp:flex fp:flex-col fp:sm:flex-row fp:sm:items-stretch">
				<Button
					type="button"
					size="lg"
					onClick={ onClick }
					disabled={ busy }
					className={ cn(
						'fp:relative fp:z-10 fp:w-full fp:sm:w-auto fp:sm:min-w-32',
						status &&
							'fp:rounded-b-none fp:sm:rounded-r-none fp:sm:rounded-bl-md'
					) }
				>
					{ isGenerating && <Loader2 className="fp:animate-spin" /> }
					{ isGenerating
						? __( 'Generating…', 'fakerpress' )
						: __( 'Generate', 'fakerpress' ) }
				</Button>

				{ status && (
					<div
						key={
							results?.finishedAt ??
							errorDetails?.finishedAt ??
							'generating'
						}
						role="status"
						aria-live="polite"
						data-status={ status }
						className={ cn(
							'fp:relative fp:flex fp:min-h-10 fp:min-w-0 fp:flex-wrap fp:items-center fp:gap-x-3 fp:gap-y-1 fp:overflow-hidden fp:sm:flex-nowrap fp:border fp:px-3 fp:py-1.5 fp:text-sm',
							'fp:rounded-b-md fp:border-t-0 fp:sm:rounded-bl-none fp:sm:rounded-r-md fp:sm:border-t fp:sm:border-l-0',
							'fp:animate-result-in fp:motion-reduce:animate-none',
							busy &&
								'fp:border-border/40 fp:bg-muted fp:text-muted-foreground',
							( status === 'success' || status === 'undone' ) &&
								'fp:border-emerald-700/25 fp:bg-emerald-50 fp:text-emerald-950',
							status === 'partial' &&
								'fp:border-amber-700/25 fp:bg-amber-50 fp:text-amber-950',
							status === 'error' &&
								'fp:border-red-700/25 fp:bg-red-50 fp:text-red-950'
						) }
					>
						{ busy && (
							<>
								<span className="fp:tabular-nums">
									{ run.progress &&
										sprintf(
											/* translators: 1: Items gone through so far, 2: Items the run made. */
											__(
												'Undoing: %1$d of %2$d',
												'fakerpress'
											),
											run.progress.current,
											run.progress.total
										) }
									{ ! run.progress &&
										( progress
											? sprintf(
													/* translators: 1: Items generated so far, 2: Items requested. */
													__(
														'%1$d of %2$d generated',
														'fakerpress'
													),
													progress.current,
													progress.total
											  )
											: __(
													'Working on it',
													'fakerpress'
											  ) ) }
								</span>
								{ isGenerating && (
									<span className="fp:ml-auto fp:text-xs fp:tabular-nums">
										{ formatDuration( elapsed ) }
									</span>
								) }
								<span
									aria-hidden="true"
									className="fp:absolute fp:inset-x-0 fp:bottom-0 fp:h-0.5 fp:bg-primary/15"
								>
									<span
										className={ cn(
											'fp:block fp:h-full fp:bg-primary fp:transition-[width] fp:duration-300',
											! shownProgress &&
												'fp:w-1/3 fp:animate-pulse'
										) }
										style={
											shownProgress
												? {
														width: `${ progressPercent }%`,
												  }
												: undefined
										}
									/>
								</span>
							</>
						) }

						{ done && results && (
							<>
								{ /* Thumbnails on wide screens only; the narrow bar needs the room for the headline. */ }
								{ status === 'partial' ? (
									<AlertTriangle className="fp:size-4 fp:shrink-0 fp:text-amber-700" />
								) : (
									<span
										className={ cn(
											'fp:flex fp:size-5 fp:shrink-0 fp:items-center fp:justify-center fp:rounded-full fp:bg-emerald-600 fp:text-white',
											thumbnails.length > 0 &&
												'fp:sm:hidden'
										) }
									>
										<Check
											className="fp:size-3.5"
											strokeWidth={ 3 }
										/>
									</span>
								) }
								{ status === 'success' &&
									thumbnails.length > 0 && (
										<span className="fp:hidden fp:shrink-0 fp:-space-x-2 fp:sm:flex">
											{ thumbnails.map( ( item ) => (
												<img
													key={ item.id }
													src={ item.thumbnail ?? '' }
													alt=""
													className="fp:size-6 fp:rounded-full fp:object-cover fp:ring-2 fp:ring-emerald-50"
												/>
											) ) }
										</span>
									) }
								{ /* A failure has to stay readable on phones, so that line wraps to two lines instead of cutting off. */ }
								<span
									className={ cn(
										'fp:min-w-0 fp:max-sm:flex-1 fp:max-sm:basis-0',
										status === 'partial'
											? 'fp:line-clamp-2'
											: 'fp:truncate'
									) }
								>
									<strong className="fp:font-semibold">
										{ generatedHeadline(
											module,
											results.generated
										) }
									</strong>
									{ status === 'partial' ? (
										<span className="fp:text-amber-900/80">
											{ ' · ' }
											{ results.failed > 0
												? sprintf(
														/* translators: 1: Number of items that failed, 2: Error message of the first one. */
														_n(
															'%1$d failed: %2$s',
															'%1$d failed, first error: %2$s',
															results.failed,
															'fakerpress'
														),
														results.failed,
														results.errors[ 0 ]
															?.message ?? ''
												  )
												: sprintf(
														/* translators: 1: Meta key, 2: Reason its value was not saved. */
														__(
															'The meta "%1$s" was not saved: %2$s',
															'fakerpress'
														),
														results.metaSkipped[ 0 ]
															?.key ?? '',
														results.metaSkipped[ 0 ]
															?.message ?? ''
												  ) }
										</span>
									) : (
										<span className="fp:hidden fp:text-emerald-900/70 fp:sm:inline">
											{ ' · ' }
											<span className="fp:tabular-nums">
												{ formatDuration(
													results.time
												) }
											</span>
										</span>
									) }
								</span>
							</>
						) }

						{ undone && (
							<>
								{ undone.error ? (
									<AlertTriangle className="fp:size-4 fp:shrink-0 fp:text-red-700" />
								) : (
									<Undo2 className="fp:size-4 fp:shrink-0 fp:text-emerald-700" />
								) }
								<span className="fp:line-clamp-2 fp:min-w-0 fp:max-sm:flex-1 fp:max-sm:basis-0">
									<strong className="fp:font-semibold">
										{ undone.error
											? __( 'Undo stopped', 'fakerpress' )
											: __( 'Run undone', 'fakerpress' ) }
									</strong>
									{ ' · ' }
									{ sprintf(
										/* translators: %s: How many items, such as "19 items". */
										__( '%s deleted', 'fakerpress' ),
										countLabel( 'items', undone.deleted )
									) }
									{ undone.error && ` · ${ undone.error }` }
								</span>
							</>
						) }

						{ status === 'error' && ! undone && (
							<>
								<AlertTriangle className="fp:size-4 fp:shrink-0 fp:text-red-700" />
								<span className="fp:min-w-0 fp:truncate fp:max-sm:flex-1 fp:max-sm:basis-0">
									<strong className="fp:font-semibold">
										{ partial
											? sprintf(
													/* translators: %d: Number of items generated before the error. */
													__(
														'Stopped after %d',
														'fakerpress'
													),
													partial
											  )
											: __(
													"Couldn't generate",
													'fakerpress'
											  ) }
									</strong>
									<span className="fp:text-red-900/75">
										{ ' · ' }
										{ error }
									</span>
								</span>
							</>
						) }

						{ ! busy && !! run.contents?.total && (
							<span className="fp:order-last fp:flex fp:basis-full fp:items-center fp:gap-3 fp:sm:order-none fp:sm:ml-auto fp:sm:basis-auto">
								<RunActions
									contents={ run.contents }
									className={ actionClass }
									onRefresh={ run.refresh }
									onUndo={ run.undo }
								/>
							</span>
						) }

						{ ! busy && ! undone && (
							<button
								type="button"
								onClick={ () => setDetailsOpen( true ) }
								className={ cn(
									actionClass,
									'fp:ml-auto fp:gap-0.5',
									!! run.contents?.total && 'fp:sm:ml-0'
								) }
							>
								{ status === 'error'
									? __( 'Details', 'fakerpress' )
									: __( 'View details', 'fakerpress' ) }
								<ChevronRight className="fp:size-4" />
							</button>
						) }

						{ ! busy && onDismiss && (
							<button
								type="button"
								onClick={ onDismiss }
								aria-label={ __( 'Dismiss', 'fakerpress' ) }
								className="fp:-mr-1 fp:inline-flex fp:size-6 fp:shrink-0 fp:cursor-pointer fp:items-center fp:justify-center fp:rounded-sm fp:bg-transparent fp:opacity-60 fp:hover:opacity-100 fp:focus-visible:ring-2 fp:focus-visible:ring-current/30 fp:focus-visible:outline-none"
							>
								<X className="fp:size-4" />
							</button>
						) }
					</div>
				) }
			</div>

			{ undone && undone.kept.length > 0 && (
				<Alert
					data-kept
					className="fp:mt-3 fp:border-amber-700/25 fp:bg-amber-50 fp:text-amber-950"
				>
					<AlertTriangle />
					<AlertTitle className="fp:line-clamp-none">
						{ __( 'Some items were kept', 'fakerpress' ) }
					</AlertTitle>
					<AlertDescription className="fp:text-amber-950/80">
						{ undone.kept.map( ( line ) => (
							<p key={ `${ line.type }|${ line.reason }` }>
								{ sprintf(
									/* translators: 1: How many items, such as "2 posts", 2: Why they were kept, such as "they have comments from outside this run." */
									__( '%1$s: %2$s', 'fakerpress' ),
									countLabel( line.type, line.ids.length ),
									line.message
								) }
							</p>
						) ) }
					</AlertDescription>
				</Alert>
			) }

			{ ! undone && warnings.length > 0 && (
				<Alert
					variant={ refused ? 'destructive' : 'default' }
					data-warnings={ refused ? 'error' : 'warning' }
					className={ cn(
						'fp:mt-3',
						! refused &&
							'fp:border-amber-700/25 fp:bg-amber-50 fp:text-amber-950'
					) }
				>
					<AlertTriangle />
					<AlertTitle className="fp:line-clamp-none">
						{ refused
							? __(
									'Nothing in your request could be used',
									'fakerpress'
							  )
							: _n(
									'One value in your request was left out',
									'Some values in your request were left out',
									warnings.length,
									'fakerpress'
							  ) }
					</AlertTitle>
					<AlertDescription
						className={ cn( ! refused && 'fp:text-amber-950/80' ) }
					>
						{ warnings.map( ( warning ) => (
							<p
								key={ [
									warning.code,
									warning.data?.field,
									warning.data?.value,
								].join( '|' ) }
							>
								{ warning.message }
							</p>
						) ) }
					</AlertDescription>
				</Alert>
			) }

			{ ( results || errorDetails ) && (
				<GenerateDetailsDialog
					open={ detailsOpen }
					onOpenChange={ setDetailsOpen }
					module={ module }
					results={ results }
					errorDetails={ errorDetails }
				/>
			) }
		</div>
	);
}
