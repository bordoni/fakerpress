import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import '@testing-library/jest-dom';
import apiFetch from '@wordpress/api-fetch';
import SettingsPage from '../settings';

const apiFetchMock = apiFetch as unknown as jest.Mock;

const openConfirmDialog = async () => {
	await userEvent.type(
		screen.getByPlaceholderText( 'The cold never bothered me anyway!' ),
		'Let it Go!'
	);
	await userEvent.click( screen.getByRole( 'button', { name: /Delete!/i } ) );
	await userEvent.click(
		screen.getByRole( 'button', { name: /Delete All Data/i } )
	);
};

describe( 'SettingsPage', () => {
	beforeEach( () => {
		( window as any ).fakerpressPageConfig = {
			page: 'settings',
			restRoot: 'http://localhost/wp-json/',
			restNonce: 'test-nonce',
			requestNonce: 'settings-request-nonce',
			ajaxUrl: 'http://localhost/wp-admin/admin-ajax.php',
			ajaxNonces: {},
			data: {
				erase_phrase: 'Let it Go!',
				generate_capability: 'publish_posts',
				generate_capability_effective: 'publish_posts',
				generate_capabilities: [
					{ value: 'manage_options', label: 'Administrators' },
					{
						value: 'publish_posts',
						label: 'Authors, Editors and Administrators',
					},
				],
				has_pixabay_key: false,
			},
		};

		apiFetchMock.mockReset();
	} );

	it( 'shows the saved generate capability, with nothing to save yet', () => {
		render( <SettingsPage /> );

		expect(
			screen.getByRole( 'combobox', { name: /Who can generate/i } )
		).toHaveTextContent(
			'Authors, Editors and Administrators (publish_posts)'
		);
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();
	} );

	it( 'posts the chosen capability with the settings request nonce', async () => {
		// The select needs these, which jsdom does not have.
		Element.prototype.hasPointerCapture = () => false;
		Element.prototype.scrollIntoView = () => {};

		let submitted: HTMLFormElement | null = null;
		const submit = jest
			.spyOn( HTMLFormElement.prototype, 'submit' )
			.mockImplementation( function ( this: HTMLFormElement ) {
				submitted = this;
			} );

		render( <SettingsPage /> );

		await userEvent.click(
			screen.getByRole( 'combobox', { name: /Who can generate/i } )
		);
		await userEvent.click(
			screen.getByRole( 'option', { name: /manage_options/ } )
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );

		const fields = Object.fromEntries(
			new FormData( submitted as unknown as HTMLFormElement )
		);
		expect( fields ).toMatchObject( {
			_wpnonce: 'settings-request-nonce',
			'fakerpress[generate_capability]': 'manage_options',
			'fakerpress[actions][save]': '1',
		} );

		submit.mockRestore();
	} );

	it( 'says when code on the site overrides the setting', () => {
		(
			window as any
		 ).fakerpressPageConfig.data.generate_capability_effective =
			'manage_options';
		render( <SettingsPage /> );

		expect(
			screen.getByText( /currently requires the "manage_options"/ )
		).toBeInTheDocument();
	} );

	it( 'renders erase phrase input', () => {
		render( <SettingsPage /> );

		const input = screen.getByPlaceholderText(
			'The cold never bothered me anyway!'
		);
		expect( input ).toBeInTheDocument();
	} );

	it( 'renders a password input for the Pixabay API key', () => {
		render( <SettingsPage /> );

		const input = screen.getByLabelText( 'Pixabay API key' );
		expect( input ).toHaveAttribute( 'type', 'password' );
		expect( input ).toHaveValue( '' );
		expect(
			screen.getByRole( 'button', { name: /Save API key/i } )
		).toBeDisabled();
	} );

	it( 'posts the Pixabay key through the settings form handler', async () => {
		let submitted: HTMLFormElement | null = null;
		const submit = jest
			.spyOn( HTMLFormElement.prototype, 'submit' )
			.mockImplementation( function ( this: HTMLFormElement ) {
				submitted = this;
			} );

		render( <SettingsPage /> );

		await userEvent.type(
			screen.getByLabelText( 'Pixabay API key' ),
			'test-key'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: /Save API key/i } )
		);

		expect( submit ).toHaveBeenCalledTimes( 1 );
		const data = new FormData( submitted! );
		expect( data.getAll( '_wpnonce' ) ).toEqual( [
			'settings-request-nonce',
		] );
		expect( data.get( 'fakerpress[pixabay_api_key]' ) ).toBe( 'test-key' );
		expect( data.get( 'fakerpress[actions][save_pixabay_key]' ) ).toBe(
			'1'
		);

		submit.mockRestore();
	} );

	it( 'Delete button disabled when phrase does not match', () => {
		render( <SettingsPage /> );

		const deleteButton = screen.getByRole( 'button', {
			name: /Delete!/i,
		} );
		expect( deleteButton ).toBeDisabled();
	} );

	it( 'Delete button enabled when phrase matches', async () => {
		render( <SettingsPage /> );

		const input = screen.getByPlaceholderText(
			'The cold never bothered me anyway!'
		);
		await userEvent.type( input, 'Let it Go!' );

		const deleteButton = screen.getByRole( 'button', {
			name: /Delete!/i,
		} );
		expect( deleteButton ).not.toBeDisabled();
	} );

	it( 'erases in batches until the endpoint reports done', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 2 }, total: 2 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: null,
					batch: [ { type: 'posts', deleted: 1, failed: 0 } ],
					deleted: 1,
					failed: 0,
				},
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [ { type: 'posts', deleted: 1, failed: 0 } ],
					deleted: 1,
					failed: 0,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( '2 items erased.' )
		).toBeInTheDocument();

		expect( apiFetchMock ).toHaveBeenNthCalledWith(
			1,
			expect.objectContaining( {
				path: '/fakerpress/v1/erase/status',
				method: 'GET',
			} )
		);
		expect( apiFetchMock ).toHaveBeenNthCalledWith(
			2,
			expect.objectContaining( {
				path: '/fakerpress/v1/erase',
				method: 'POST',
				data: { force: true, batch_size: 100 },
			} )
		);
		expect( apiFetchMock ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'reports partial failures', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 2 }, total: 2 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [
						{
							type: 'posts',
							deleted: 1,
							kept: 0,
							unconfirmed: 0,
							failed: 1,
							failed_ids: [ 9 ],
						},
					],
					deleted: 1,
					kept: 0,
					unconfirmed: 0,
					failed: 1,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'1 item erased. 1 item could not be erased.'
			)
		).toBeInTheDocument();
	} );

	it( 'reports items kept because of comments people wrote', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 2 }, total: 2 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [
						{
							type: 'posts',
							deleted: 1,
							kept: 1,
							unconfirmed: 0,
							kept_ids: [ 42 ],
							unconfirmed_ids: [],
							failed: 0,
						},
					],
					deleted: 1,
					kept: 1,
					unconfirmed: 0,
					failed: 0,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'1 item erased. 1 item kept because it has comments FakerPress did not create.'
			)
		).toBeInTheDocument();
	} );

	it( 'counts kept items of different types that share an ID once each', async () => {
		const line = ( type: string ) => ( {
			type,
			deleted: 0,
			kept: 0,
			unconfirmed: 1,
			kept_ids: [],
			unconfirmed_ids: [ 7 ],
			failed: 0,
		} );

		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 1, users: 1 }, total: 2 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [ line( 'posts' ), line( 'users' ) ],
					deleted: 0,
					kept: 0,
					unconfirmed: 2,
					failed: 0,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'2 items kept because FakerPress may not have generated them.'
			)
		).toBeInTheDocument();
	} );

	it( 'resumes from the cursor when a request runs out of its scan budget', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 3 }, total: 3 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: { module: 'posts', offset: 1000 },
					batch: [],
					deleted: 0,
					kept: 0,
					unconfirmed: 0,
					failed: 0,
				},
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [
						{
							type: 'posts',
							deleted: 3,
							kept: 0,
							unconfirmed: 0,
							kept_ids: [],
							unconfirmed_ids: [],
							failed: 0,
						},
					],
					deleted: 3,
					kept: 0,
					unconfirmed: 0,
					failed: 0,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( '3 items erased.' )
		).toBeInTheDocument();

		expect( apiFetchMock ).toHaveBeenNthCalledWith(
			3,
			expect.objectContaining( {
				path: '/fakerpress/v1/erase',
				method: 'POST',
				data: {
					force: true,
					batch_size: 100,
					next_module: 'posts',
					next_offset: 1000,
				},
			} )
		);
	} );

	it( 'counts an item that failed in several requests once', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { attachments: 3 }, total: 3 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: { module: 'attachments', offset: 1 },
					batch: [
						{
							type: 'attachments',
							deleted: 1,
							kept: 0,
							unconfirmed: 0,
							kept_ids: [],
							unconfirmed_ids: [],
							failed: 1,
							failed_ids: [ 5 ],
						},
					],
					deleted: 1,
					kept: 0,
					unconfirmed: 0,
					failed: 1,
				},
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [
						{
							type: 'attachments',
							deleted: 1,
							kept: 0,
							unconfirmed: 0,
							kept_ids: [],
							unconfirmed_ids: [],
							failed: 1,
							failed_ids: [ 5 ],
						},
					],
					deleted: 1,
					kept: 0,
					unconfirmed: 0,
					failed: 1,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'2 items erased. 1 item could not be erased.'
			)
		).toBeInTheDocument();
	} );

	it( 'still erases when the status counts nothing', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: {}, total: 0 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: true,
					next: null,
					batch: [],
					deleted: 0,
					failed: 0,
				},
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( 'There was nothing to erase.' )
		).toBeInTheDocument();
		expect( apiFetchMock ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'reports a malformed batch response', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 1 }, total: 1 },
			} )
			.mockResolvedValueOnce( { data: { deleted: 1 } } );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'Unexpected response from the erase endpoint.'
			)
		).toBeInTheDocument();
		expect( apiFetchMock ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'shows the error returned by the REST endpoint', async () => {
		apiFetchMock.mockRejectedValueOnce( {
			message: 'Sorry, you are not allowed to do that.',
		} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( 'Sorry, you are not allowed to do that.' )
		).toBeInTheDocument();
	} );

	it( 'reports a malformed status response instead of saying there was nothing to erase', async () => {
		apiFetchMock.mockResolvedValueOnce( { data: {} } );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'Unexpected response from the erase endpoint.'
			)
		).toBeInTheDocument();
		expect( apiFetchMock ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps Save disabled while an erase runs', async () => {
		Element.prototype.hasPointerCapture = () => false;
		Element.prototype.scrollIntoView = () => {};

		let finishBatch: ( value: unknown ) => void = () => {};

		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 1 }, total: 1 },
			} )
			.mockReturnValueOnce(
				new Promise( ( resolve ) => {
					finishBatch = resolve;
				} )
			);

		render( <SettingsPage /> );
		await userEvent.click(
			screen.getByRole( 'combobox', { name: /Who can generate/i } )
		);
		await userEvent.click(
			await screen.findByRole( 'option', {
				name: /Administrators \(manage_options\)/,
			} )
		);
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeEnabled();

		await openConfirmDialog();

		expect(
			await screen.findByRole( 'button', { name: 'Save' } )
		).toBeDisabled();

		finishBatch( {
			data: {
				done: true,
				next: null,
				batch: [],
				deleted: 0,
				kept: 0,
				unconfirmed: 0,
				failed: 0,
			},
		} );
	} );

	it( 'reports a batch response without its batch list', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 1 }, total: 1 },
			} )
			.mockResolvedValueOnce( { data: { done: true, failed: 1 } } );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'Unexpected response from the erase endpoint.'
			)
		).toBeInTheDocument();
		expect(
			screen.queryByText( 'There was nothing to erase.' )
		).not.toBeInTheDocument();
	} );

	it( 'shows progress while batches run and the final count when done', async () => {
		let finishBatch: ( value: unknown ) => void = () => {};
		const line = ( deleted: number, keptIds: number[] ) => ( {
			type: 'posts',
			deleted,
			kept: keptIds.length,
			unconfirmed: 0,
			kept_ids: keptIds,
			unconfirmed_ids: [],
			failed: 0,
			failed_ids: [],
		} );

		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 4 }, total: 4 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: { module: 'posts', offset: 1 },
					batch: [ line( 2, [ 7 ] ) ],
					deleted: 2,
					kept: 1,
					unconfirmed: 0,
					failed: 0,
				},
			} )
			.mockReturnValueOnce(
				new Promise( ( resolve ) => {
					finishBatch = resolve;
				} )
			);

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( 'Erasing 2 of 4…' )
		).toBeInTheDocument();
		expect( screen.getByText( '50%' ) ).toBeInTheDocument();

		finishBatch( {
			data: {
				done: true,
				next: null,
				batch: [ line( 1, [ 7 ] ) ],
				deleted: 1,
				kept: 1,
				unconfirmed: 0,
				failed: 0,
			},
		} );

		expect(
			await screen.findByText(
				'3 items erased. 1 item kept because it has comments FakerPress did not create.'
			)
		).toBeInTheDocument();
		expect( screen.getByText( 'Erased 3 of 4' ) ).toBeInTheDocument();
		expect( screen.getByText( '75%' ) ).toBeInTheDocument();
	} );

	it( 'grows the bar when the status counted fewer items than the run walks', async () => {
		let finishBatch: ( value: unknown ) => void = () => {};
		const line = ( deleted: number, keptIds: number[] ) => ( {
			type: 'posts',
			deleted,
			kept: keptIds.length,
			unconfirmed: 0,
			kept_ids: keptIds,
			unconfirmed_ids: [],
			failed: 0,
			failed_ids: [],
		} );

		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: {}, total: 0 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: { module: 'posts', offset: 1 },
					batch: [ line( 2, [ 7 ] ) ],
					deleted: 2,
					kept: 1,
					unconfirmed: 0,
					failed: 0,
				},
			} )
			.mockReturnValueOnce(
				new Promise( ( resolve ) => {
					finishBatch = resolve;
				} )
			);

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText( 'Erasing 2 of 3…' )
		).toBeInTheDocument();
		expect( screen.getByText( '67%' ) ).toBeInTheDocument();

		finishBatch( {
			data: {
				done: true,
				next: null,
				batch: [ line( 1, [ 7 ] ) ],
				deleted: 1,
				kept: 1,
				unconfirmed: 0,
				failed: 0,
			},
		} );

		expect(
			await screen.findByText(
				'3 items erased. 1 item kept because it has comments FakerPress did not create.'
			)
		).toBeInTheDocument();
		expect( screen.getByText( 'Erased 3 of 4' ) ).toBeInTheDocument();
		expect( screen.getByText( '75%' ) ).toBeInTheDocument();
	} );

	it( 'reports a cursor it cannot use', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 1 }, total: 1 },
			} )
			.mockResolvedValueOnce( {
				data: { done: false, next: {}, batch: [], deleted: 0 },
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'Unexpected response from the erase endpoint.'
			)
		).toBeInTheDocument();
		expect( apiFetchMock ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'says how many items were erased before a request failed', async () => {
		apiFetchMock
			.mockResolvedValueOnce( {
				data: { counts: { posts: 200 }, total: 200 },
			} )
			.mockResolvedValueOnce( {
				data: {
					done: false,
					next: { module: 'posts', offset: 0 },
					batch: [],
					deleted: 100,
				},
			} )
			.mockRejectedValueOnce( {
				code: 'internal_server_error',
				message: 'There has been a critical error on this website.',
			} );

		render( <SettingsPage /> );
		await openConfirmDialog();

		expect(
			await screen.findByText(
				'There has been a critical error on this website. 100 items were erased before it stopped.'
			)
		).toBeInTheDocument();
	} );
} );
