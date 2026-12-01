import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import '@testing-library/jest-dom';
import apiFetch from '@wordpress/api-fetch';
import HistoryPage from '../history';

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const finishedRun = {
	run_id: '01936c1e-8f2a-7c3b-9d4e-5f60718293a4',
	module: 'posts',
	started: '2026-12-01T12:00:00.000Z',
	items: 3,
	batches: 1,
	finished: '2026-12-01T12:00:04.000Z',
	active: false,
};

const activeRun = {
	run_id: '01936c1e-8f2a-7c3b-9d4e-5f60718293b3',
	module: 'users',
	started: '2026-12-01T12:05:00.000Z',
	items: 5,
	batches: 1,
	finished: null,
	active: true,
};

describe( 'HistoryPage', () => {
	beforeEach( () => {
		mockApiFetch.mockReset();
	} );

	it( 'lists the generation runs', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			data: { runs: [ finishedRun ] },
		} );

		render( <HistoryPage /> );

		expect(
			screen.getByText( 'Loading generation runs…' )
		).toBeInTheDocument();

		await waitFor( () => {
			expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/fakerpress/v1/runs',
			method: 'GET',
		} );

		expect( screen.getByText( '3' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Finished' ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Erase' } )
		).toBeInTheDocument();
	} );

	it( 'says when there are no runs yet', async () => {
		mockApiFetch.mockResolvedValueOnce( { data: { runs: [] } } );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect(
				screen.getByText( /No generation runs yet/ )
			).toBeInTheDocument();
		} );
	} );

	it( 'does not offer erasing for a run that is still active', async () => {
		mockApiFetch.mockResolvedValueOnce( { data: { runs: [ activeRun ] } } );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect( screen.getByText( 'In progress' ) ).toBeInTheDocument();
		} );

		expect(
			screen.queryByRole( 'button', { name: 'Erase' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows an error when loading the history fails', async () => {
		mockApiFetch.mockRejectedValueOnce( {
			code: 'rest_error',
			message: 'No runs for you today.',
		} );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect(
				screen.getByText( 'No runs for you today.' )
			).toBeInTheDocument();
		} );
	} );

	it( 'erases a run once it is confirmed', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			data: { runs: [ finishedRun ] },
		} );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
		} );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Erase' } )
		);

		expect( screen.getByText( 'Erase this run?' ) ).toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );

		mockApiFetch.mockResolvedValueOnce( {
			data: {
				run_id: finishedRun.run_id,
				deleted: { posts: 3 },
				deleted_total: 3,
				remaining: 0,
				complete: true,
			},
		} );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Delete run items' } )
		);

		await waitFor( () => {
			expect(
				screen.getByText( '3 generated items were deleted.' )
			).toBeInTheDocument();
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: `/fakerpress/v1/runs/erase/${ finishedRun.run_id }?batch_size=20`,
			method: 'DELETE',
		} );

		// The erased run leaves the list.
		expect(
			screen.getByText( /No generation runs yet/ )
		).toBeInTheDocument();
	} );

	it( 'repeats the delete request until the run is empty', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			data: { runs: [ finishedRun ] },
		} );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
		} );

		mockApiFetch
			.mockResolvedValueOnce( {
				data: {
					run_id: finishedRun.run_id,
					deleted: { posts: 2 },
					deleted_total: 20,
					remaining: 3,
					complete: false,
				},
			} )
			.mockResolvedValueOnce( {
				data: {
					run_id: finishedRun.run_id,
					deleted: { posts: 1 },
					deleted_total: 3,
					remaining: 0,
					complete: true,
				},
			} );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Erase' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Delete run items' } )
		);

		await waitFor( () => {
			expect(
				screen.getByText( '23 generated items were deleted.' )
			).toBeInTheDocument();
		} );

		const deletes = mockApiFetch.mock.calls.filter(
			( [ request ] ) =>
				( request as { method?: string } ).method === 'DELETE'
		);

		expect( deletes ).toHaveLength( 2 );
	} );

	it( 'reports an erase failure and keeps the run listed', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			data: { runs: [ finishedRun ] },
		} );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
		} );

		mockApiFetch.mockRejectedValueOnce( {
			code: 'fakerpress_run_not_finished',
			message: 'This run has not finished yet.',
		} );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Erase' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Delete run items' } )
		);

		await waitFor( () => {
			expect(
				screen.getByText( 'This run has not finished yet.' )
			).toBeInTheDocument();
		} );

		expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
	} );

	it( 'keeps a partially erased run listed so it can be retried', async () => {
		mockApiFetch.mockResolvedValueOnce( {
			data: { runs: [ finishedRun ] },
		} );

		render( <HistoryPage /> );

		await waitFor( () => {
			expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
		} );

		mockApiFetch
			.mockResolvedValueOnce( {
				data: {
					run_id: finishedRun.run_id,
					deleted: { posts: 2 },
					deleted_total: 2,
					remaining: 1,
					complete: false,
				},
			} )
			.mockResolvedValueOnce( {
				data: {
					run_id: finishedRun.run_id,
					deleted: { posts: 0 },
					deleted_total: 0,
					remaining: 1,
					complete: false,
				},
			} );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Erase' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Delete run items' } )
		);

		await waitFor( () => {
			expect(
				screen.getByText( /Try erasing again/ )
			).toBeInTheDocument();
		} );

		expect( screen.getByText( 'Posts' ) ).toBeInTheDocument();
	} );
} );
