import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { ChevronDown, ExternalLink, Undo2 } from 'lucide-react';
import { Button } from '../ui/button';
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
} from '../ui/dialog';
import {
	DropdownMenu,
	DropdownMenuContent,
	DropdownMenuItem,
	DropdownMenuTrigger,
} from '../ui/dropdown-menu';
import { countLabel } from '../../lib/generate-labels';
import type { RunContents } from '../../lib/types';

interface RunActionsProps {
	contents: RunContents;
	className: string;
	onRefresh: () => Promise< boolean | null >;
	onUndo: () => void;
}

/**
 * Links to the WordPress lists of what a run made, and the button that undoes it after a confirmation.
 *
 * @param props           Component props.
 * @param props.contents
 * @param props.className
 * @param props.onRefresh
 * @param props.onUndo
 */
export function RunActions( {
	contents,
	className,
	onRefresh,
	onUndo,
}: RunActionsProps ) {
	const [ confirming, setConfirming ] = useState( false );
	const [ check, setCheck ] = useState< 'pending' | 'done' | 'failed' >(
		'pending'
	);
	const lists = contents.items.filter( ( item ) => item.url );
	const newTab = (
		<span className="fp:sr-only">
			{ __( '(opens in a new tab)', 'fakerpress' ) }
		</span>
	);

	if ( ! confirming && contents.total === 0 ) {
		return null;
	}

	return (
		<span className="fp:order-last fp:flex fp:basis-full fp:items-center fp:gap-3 fp:empty:hidden fp:sm:order-none fp:sm:ml-auto fp:sm:basis-auto">
			{ lists.length === 1 && (
				<a
					href={ lists[ 0 ].url ?? '' }
					target="_blank"
					rel="noreferrer"
					className={ className }
				>
					{ __( 'View in list', 'fakerpress' ) }
					<ExternalLink className="fp:size-3.5" />
					{ newTab }
				</a>
			) }
			{ lists.length > 1 && (
				<DropdownMenu>
					<DropdownMenuTrigger className={ className }>
						{ __( 'View in list', 'fakerpress' ) }
						<ChevronDown className="fp:size-4" />
					</DropdownMenuTrigger>
					<DropdownMenuContent align="start">
						{ lists.map( ( item ) => (
							<DropdownMenuItem
								key={ `${ item.type }|${ item.subtype }` }
								asChild
								className="fp:cursor-pointer fp:text-foreground fp:no-underline"
							>
								<a
									href={ item.url ?? '' }
									target="_blank"
									rel="noreferrer"
								>
									{ sprintf(
										/* translators: 1: Kind of item, such as Posts, 2: How many the run made. */
										__( '%1$s (%2$d)', 'fakerpress' ),
										item.label,
										item.count
									) }
									<ExternalLink className="fp:ml-auto" />
									{ newTab }
								</a>
							</DropdownMenuItem>
						) ) }
					</DropdownMenuContent>
				</DropdownMenu>
			) }

			{ contents.can_undo && (
				<button
					type="button"
					className={ className }
					onClick={ async () => {
						setCheck( 'pending' );
						setConfirming( true );

						const worked = await onRefresh();
						if ( worked !== null ) {
							setCheck( worked ? 'done' : 'failed' );
						}
					} }
				>
					<Undo2 className="fp:size-3.5" />
					{ __( 'Undo', 'fakerpress' ) }
				</button>
			) }

			<Dialog open={ confirming } onOpenChange={ setConfirming }>
				<DialogContent>
					<DialogHeader>
						<DialogTitle>
							{ __( 'Undo this run?', 'fakerpress' ) }
						</DialogTitle>
						<DialogDescription>
							{ __(
								'This permanently deletes what this run made. It skips the trash and can’t be reversed.',
								'fakerpress'
							) }
						</DialogDescription>
					</DialogHeader>
					<ul className="fp:m-0 fp:divide-y fp:divide-border/20 fp:rounded-md fp:border fp:border-border/30 fp:text-sm">
						{ contents.items.map( ( item ) => (
							<li
								key={ `${ item.type }|${ item.subtype }` }
								className="fp:m-0 fp:flex fp:justify-between fp:px-3 fp:py-2"
							>
								<span>{ item.label }</span>
								<span className="fp:font-medium fp:tabular-nums">
									{ item.count }
								</span>
							</li>
						) ) }
					</ul>
					<p className="fp:m-0 fp:text-sm fp:text-muted-foreground">
						{ __(
							'What FakerPress can tell the rest of the site uses is kept, such as a post with other comments or an image in another post. You’ll see what was kept and why.',
							'fakerpress'
						) }
					</p>
					{ check === 'failed' && (
						<p
							role="alert"
							className="fp:m-0 fp:text-sm fp:text-destructive"
						>
							{ __(
								'These counts could not be checked, so nothing can be deleted now. Close this and try again.',
								'fakerpress'
							) }
						</p>
					) }
					<DialogFooter>
						<Button
							type="button"
							variant="outline"
							onClick={ () => setConfirming( false ) }
						>
							{ __( 'Cancel', 'fakerpress' ) }
						</Button>
						<Button
							type="button"
							variant="destructive"
							disabled={
								check !== 'done' || contents.total === 0
							}
							onClick={ () => {
								setConfirming( false );
								onUndo();
							} }
						>
							{ sprintf(
								/* translators: %s: How many items, such as "19 items". */
								__( 'Delete %s', 'fakerpress' ),
								countLabel( 'items', contents.total )
							) }
						</Button>
					</DialogFooter>
				</DialogContent>
			</Dialog>
		</span>
	);
}
