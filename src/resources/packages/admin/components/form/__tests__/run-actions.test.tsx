import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import '@testing-library/jest-dom';
import { GenerateButton } from '../generate-button';
import type {
	GenerateError,
	GenerateResult,
	RunContents,
	RunUndoBatch,
} from '../../../lib/types';

const mockApiFetch = apiFetch as unknown as jest.Mock;
const RUN = '01936c1e-8f2a-7c3b-9d4e-5f60718293a4';

const results: GenerateResult = {
	generated: 2,
	failed: 0,
	errors: [],
	metaSkipped: [],
	warnings: [],
	ids: [ 11, 12 ],
	links: [],
	time: 1.2,
	items: [],
	listUrl: null,
	runId: RUN,
	batches: [],
	finishedAt: '2026-12-23T14:00:01.000Z',
};

const posts = {
	type: 'posts',
	subtype: 'post',
	label: 'Posts',
	count: 2,
	url: 'https://example.test/wp-admin/edit.php?fakerpress_run=' + RUN,
};
const media = {
	type: 'attachments',
	subtype: 'attachment',
	label: 'Media',
	count: 3,
	url: 'https://example.test/wp-admin/upload.php?fakerpress_run=' + RUN,
};

function contents( ...items: RunContents[ 'items' ] ): RunContents {
	return {
		run_id: RUN,
		total: items.reduce( ( sum, item ) => sum + item.count, 0 ),
		can_undo: true,
		items,
	};
}

function answer(
	lists: RunContents[],
	batches: ( Partial< RunUndoBatch > | Error )[] = []
) {
	mockApiFetch.mockImplementation( ( { path } ) => {
		if ( path.startsWith( '/fakerpress/v1/runs/items' ) ) {
			return Promise.resolve( {
				data: lists.length > 1 ? lists.shift() : lists[ 0 ],
			} );
		}
		const batch = batches.shift();
		return batch instanceof Error
			? Promise.reject( batch )
			: Promise.resolve( {
					data: {
						done: true,
						next: null,
						deleted: {},
						kept: [],
						...batch,
					},
			  } );
	} );
}

const undoCalls = () =>
	mockApiFetch.mock.calls
		.map( ( [ options ] ) => options )
		.filter( ( { path } ) => path === '/fakerpress/v1/runs/undo' );

async function renderResult( props = {} ) {
	render(
		<GenerateButton
			onClick={ jest.fn() }
			isGenerating={ false }
			progress={ null }
			results={ results }
			error={ null }
			{ ...props }
		/>
	);
	await act( async () => {} );
}

describe( 'the run in the result bar', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it( 'links straight to the list when the run made one kind of item', async () => {
		answer( [ contents( posts ) ] );
		await renderResult();

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: `/fakerpress/v1/runs/items?run_id=${ RUN }`,
		} );
		expect(
			screen.getByRole( 'link', { name: /view in list/i } )
		).toHaveAttribute( 'href', posts.url );
	} );

	it( 'lists every kind of item the user can open', async () => {
		const user = userEvent.setup();
		answer( [
			contents( posts, media, { ...posts, subtype: 'page', url: null } ),
		] );
		await renderResult();

		await user.click(
			screen.getByRole( 'button', { name: /view in list/i } )
		);

		const items = screen.getAllByRole( 'menuitem' );
		expect( items ).toHaveLength( 2 );
		expect( items[ 0 ] ).toHaveTextContent( 'Posts (2)' );
		expect( items[ 1 ] ).toHaveTextContent( 'Media (3)' );
		expect( items[ 1 ] ).toHaveAttribute( 'href', media.url );
	} );

	it( 'does not offer undo to people who cannot', async () => {
		answer( [ { ...contents( posts ), can_undo: false } ] );
		await renderResult();

		expect(
			screen.getByRole( 'link', { name: /view in list/i } )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Undo' } )
		).not.toBeInTheDocument();
	} );

	it( 'asks first, with counts, and does nothing on cancel', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts, media ) ] );
		await renderResult();

		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		const dialog = screen.getByRole( 'dialog' );
		expect( dialog ).toHaveTextContent( 'can’t be reversed' );
		expect( dialog ).toHaveTextContent( 'Posts2' );
		expect( dialog ).toHaveTextContent( 'Media3' );

		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);
		expect( undoCalls() ).toHaveLength( 0 );
	} );

	it( 'undoes in batches, and says what was deleted and what was kept and why', async () => {
		const user = userEvent.setup();
		const line = {
			type: 'posts',
			reason: 'has_comments',
			message: 'comments from outside this run',
		};
		answer(
			[
				contents( posts, media ),
				contents( posts, media ),
				contents( posts ),
			],
			[
				{
					done: false,
					next: { type: 'posts', before: 12 },
					kept: [ { ...line, ids: [ 12 ] } ],
				},
				{
					deleted: { attachments: 3 },
					kept: [ { ...line, ids: [ 11 ] } ],
				},
			]
		);
		await renderResult();

		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Delete 5 items' } )
		);

		expect( undoCalls().map( ( { data } ) => data ) ).toEqual( [
			{ run_id: RUN, force: true },
			{
				run_id: RUN,
				force: true,
				next_type: 'posts',
				next_before: 12,
			},
		] );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'Run undone · 3 items deleted'
		);
		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			'2 posts: comments from outside this run'
		);
		expect(
			screen.getByRole( 'link', { name: /view in list/i } )
		).toHaveAttribute( 'href', posts.url );
	} );

	it( 'says how far it got when a batch fails, and lets the user try again', async () => {
		const user = userEvent.setup();
		answer(
			[ contents( posts ) ],
			[
				{
					done: false,
					next: { type: 'posts', before: 12 },
					deleted: { posts: 1 },
				},
				Object.assign( new Error( 'Server error' ), {
					data: { deleted: { posts: 2 } },
				} ),
			]
		);
		await renderResult();

		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		);

		const status = screen.getByRole( 'status' );
		expect( status ).toHaveAttribute( 'data-status', 'error' );
		expect( status ).toHaveTextContent(
			'Undo stopped · 3 items deleted · Server error'
		);
		expect(
			screen.getByRole( 'button', { name: 'Undo' } )
		).toBeInTheDocument();
	} );

	it( 'only deletes after the counts were checked again', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts ) ] );
		await renderResult();

		let check: ( value: unknown ) => void = () => {};
		mockApiFetch.mockImplementationOnce(
			() => new Promise( ( resolve ) => ( check = resolve ) )
		);
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		expect(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		).toBeDisabled();

		await act( async () => check( { data: contents( posts, media ) } ) );
		expect(
			screen.getByRole( 'button', { name: 'Delete 5 items' } )
		).toBeEnabled();
	} );

	it( 'ignores the answer for a dialog that was closed', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts ) ] );
		await renderResult();

		const checks: Array< ( value: unknown ) => void > = [];
		mockApiFetch.mockImplementation(
			() => new Promise( ( resolve ) => checks.push( resolve ) )
		);
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		await act( async () => checks[ 1 ]( { data: contents( posts ) } ) );
		await act( async () => checks[ 0 ]( { data: contents( media ) } ) );

		expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		).toBeEnabled();
	} );

	it( 'does not delete when the counts could not be checked', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts ) ] );
		await renderResult();

		mockApiFetch.mockImplementationOnce( () =>
			Promise.reject( new Error( 'Offline' ) )
		);
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			'could not be checked'
		);
		expect(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		).toBeDisabled();
	} );

	it( 'keeps the dialog open when the items were deleted elsewhere', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts ), contents() ] );
		await renderResult();
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		expect( screen.getByRole( 'dialog' ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Delete 0 items' } )
		).toBeDisabled();
	} );

	it( 'counts an item two batches kept once', async () => {
		const user = userEvent.setup();
		const line = {
			type: 'posts',
			reason: 'has_comments',
			message: 'comments from outside this run',
			ids: [ 12 ],
		};
		answer(
			[ contents( posts ) ],
			[
				{
					done: false,
					next: { type: 'posts', before: 13 },
					kept: [ line ],
				},
				{ kept: [ line ], deleted: { posts: 1 } },
			]
		);
		await renderResult();
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		);

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent( '1 post:' );
	} );

	it( 'blocks generating while it undoes', async () => {
		const user = userEvent.setup();
		answer( [ contents( posts ) ] );
		await renderResult();
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		let finish: ( value: unknown ) => void = () => {};
		mockApiFetch.mockImplementationOnce(
			() => new Promise( ( resolve ) => ( finish = resolve ) )
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Delete 2 items' } )
		);

		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'Undoing: 0 of 2'
		);
		expect(
			screen.getByRole( 'button', { name: 'Generate' } )
		).toBeDisabled();

		await act( async () =>
			finish( {
				data: {
					done: true,
					next: null,
					deleted: { posts: 2 },
					kept: [],
				},
			} )
		);
		expect(
			screen.getByRole( 'button', { name: 'Generate' } )
		).toBeEnabled();
	} );

	it( 'offers both for a run that stopped halfway', async () => {
		answer( [ contents( posts ) ] );
		const errorDetails: GenerateError = {
			message: 'Server error',
			code: 'fakerpress_generation_failed',
			status: 500,
			request: null,
			response: null,
			warnings: [],
			runId: RUN,
			batches: [],
			finishedAt: '2026-12-23T14:00:01.000Z',
		};
		await renderResult( {
			results: null,
			error: 'Server error',
			errorDetails,
		} );

		expect(
			screen.getByRole( 'link', { name: /view in list/i } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Undo' } )
		).toBeInTheDocument();
	} );

	it( 'shows the result alone when the run is not known or has nothing left', async () => {
		await renderResult( { results: { ...results, runId: null } } );
		expect( mockApiFetch ).not.toHaveBeenCalled();
		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'2 posts generated'
		);
		expect(
			screen.queryByRole( 'button', { name: 'Undo' } )
		).not.toBeInTheDocument();
	} );
} );
