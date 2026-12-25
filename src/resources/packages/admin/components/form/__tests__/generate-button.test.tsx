import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import '@testing-library/jest-dom';
import { GenerateButton } from '../generate-button';
import type { GenerateResult } from '../../../lib/types';

const results: GenerateResult = {
	generated: 2,
	failed: 0,
	errors: [],
	metaSkipped: [],
	warnings: [],
	ids: [ 11, 12 ],
	links: [],
	time: 1.234,
	items: [
		{
			id: 11,
			title: 'Hello Faker',
			type: 'post',
			status: 'publish',
			date: '2026-10-18T14:00:00+00:00',
			summary: [
				{ label: 'Status', value: 'Published' },
				{ label: 'Author', value: 'Jane Doe' },
			],
			edit_url:
				'https://example.test/wp-admin/post.php?post=11&action=edit',
			view_url: 'https://example.test/?p=11',
			thumbnail: null,
			details: {
				post_content: 'Lorem ipsum',
				meta: { fp_email: 'a@b.c' },
			},
		},
		{
			id: 12,
			title: 'Second post',
			type: 'post',
			status: 'draft',
			date: null,
			summary: [],
			edit_url: null,
			view_url: null,
			thumbnail: null,
			details: {},
		},
	],
	listUrl: 'https://example.test/wp-admin/edit.php?post_type=post',
	runId: null,
	batches: [
		{
			generated: 2,
			time: 1.234,
			request: { qty: { min: 2, max: 2 }, offset: 0 },
			response: { success: true, data: { generated: 2 } },
		},
	],
	finishedAt: '2026-10-18T14:00:01.000Z',
};

describe( 'GenerateButton', () => {
	const defaultProps = {
		onClick: jest.fn(),
		isGenerating: false,
		progress: null,
		results: null,
		error: null,
	};

	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'renders Generate button', () => {
		render( <GenerateButton { ...defaultProps } /> );

		expect(
			screen.getByRole( 'button', { name: /generate/i } )
		).toBeInTheDocument();
		expect( screen.getByRole( 'button' ) ).toHaveTextContent( 'Generate' );
		expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
	} );

	it( 'is a plain button, so a click does not also submit the form', () => {
		render( <GenerateButton { ...defaultProps } /> );

		expect( screen.getByRole( 'button' ) ).toHaveAttribute(
			'type',
			'button'
		);
	} );

	it( 'shows progress next to the button during generation', () => {
		render(
			<GenerateButton
				{ ...defaultProps }
				isGenerating={ true }
				progress={ { current: 5, total: 10 } }
			/>
		);

		expect(
			screen.getByRole( 'button', { name: /generating/i } )
		).toBeDisabled();
		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'5 of 10 generated'
		);
	} );

	it( 'names what was generated and how long it took', () => {
		render(
			<GenerateButton
				{ ...defaultProps }
				module="posts"
				results={ results }
			/>
		);

		const status = screen.getByRole( 'status' );
		expect( status ).toHaveAttribute( 'data-status', 'success' );
		expect( status ).toHaveTextContent( '2 posts generated' );
		expect( status ).toHaveTextContent( '1.23s' );
	} );

	it( 'says how many items failed and why', async () => {
		const user = userEvent.setup();
		render(
			<GenerateButton
				{ ...defaultProps }
				module="posts"
				results={ {
					...results,
					failed: 3,
					errors: [
						{ code: 'empty_content', message: 'Content is empty.' },
						{ code: 'empty_content', message: 'Content is empty.' },
						{
							code: 'db_insert_error',
							message: 'Could not insert.',
						},
					],
				} }
			/>
		);

		const status = screen.getByRole( 'status' );
		expect( status ).toHaveAttribute( 'data-status', 'partial' );
		expect( status ).toHaveTextContent( '2 posts generated' );
		expect( status ).toHaveTextContent(
			'3 failed, first error: Content is empty.'
		);

		await user.click(
			within( status ).getByRole( 'button', { name: /view details/i } )
		);
		const dialog = await screen.findByRole( 'dialog' );
		expect( dialog ).toHaveTextContent( '3 items failed' );
		expect( dialog ).toHaveTextContent(
			'Content is empty.empty_content× 2'
		);
		expect( dialog ).toHaveTextContent(
			'Could not insert.db_insert_error'
		);
	} );

	it( 'says which meta was not saved when every item was generated', () => {
		render(
			<GenerateButton
				{ ...defaultProps }
				module="post"
				results={ {
					...results,
					metaSkipped: [
						{
							key: '_wp_attached_file',
							message: 'its file path leaves the uploads folder',
							count: 2,
						},
					],
				} }
			/>
		);

		const status = screen.getByRole( 'status' );
		expect( status ).toHaveAttribute( 'data-status', 'partial' );
		expect( status ).toHaveTextContent(
			'The meta "_wp_attached_file" was not saved: its file path leaves the uploads folder'
		);
	} );

	it( 'uses the singular noun for one item', () => {
		render(
			<GenerateButton
				{ ...defaultProps }
				module="users"
				results={ { ...results, generated: 1 } }
			/>
		);

		expect( screen.getByRole( 'status' ) ).toHaveTextContent(
			'1 user generated'
		);
	} );

	it( 'opens the details dialog with every item, its links and the full data', async () => {
		const user = userEvent.setup();
		render(
			<GenerateButton
				{ ...defaultProps }
				module="posts"
				results={ results }
			/>
		);

		await user.click(
			screen.getByRole( 'button', { name: /view details/i } )
		);

		const dialog = screen.getByRole( 'dialog' );
		expect(
			within( dialog ).getByRole( 'heading', {
				name: '2 posts generated',
			} )
		).toBeInTheDocument();
		expect(
			within( dialog ).getByRole( 'link', { name: 'Hello Faker' } )
		).toHaveAttribute( 'href', results.items[ 0 ].edit_url );
		expect( within( dialog ).getByText( 'Jane Doe' ) ).toBeInTheDocument();
		expect(
			within( dialog ).getByText( 'Second post' )
		).toBeInTheDocument();
		expect(
			within( dialog ).getByRole( 'link', { name: /open list/i } )
		).toHaveAttribute( 'href', results.listUrl );

		await user.click(
			within( dialog ).getByRole( 'button', {
				name: /advanced: full data/i,
			} )
		);
		expect( within( dialog ).getByText( /fp_email/ ) ).toBeInTheDocument();

		await user.click(
			within( dialog ).getByRole( 'tab', { name: 'Request' } )
		);
		expect(
			within( dialog ).getByText( /"offset": 0/ )
		).toBeInTheDocument();
	} );

	it( 'shows the error on the button and its code in the details', async () => {
		const user = userEvent.setup();
		render(
			<GenerateButton
				{ ...defaultProps }
				module="posts"
				error="Sorry, you are not allowed to do that."
				errorDetails={ {
					message: 'Sorry, you are not allowed to do that.',
					code: 'rest_forbidden',
					status: 403,
					request: { offset: 0 },
					response: { code: 'rest_forbidden' },
					warnings: [],
					runId: null,
					batches: [],
					finishedAt: '2026-10-18T14:00:01.000Z',
				} }
			/>
		);

		const status = screen.getByRole( 'status' );
		expect( status ).toHaveAttribute( 'data-status', 'error' );
		expect( status ).toHaveTextContent( "Couldn't generate" );
		expect( status ).toHaveTextContent( 'not allowed' );

		await user.click( screen.getByRole( 'button', { name: /details/i } ) );
		const dialog = screen.getByRole( 'dialog' );
		expect(
			within( dialog ).getByText( 'rest_forbidden' )
		).toBeInTheDocument();
		expect( within( dialog ).getByText( '403' ) ).toBeInTheDocument();
	} );

	it( 'lists the items that failed in earlier batches when a later batch errors', async () => {
		const user = userEvent.setup();
		render(
			<GenerateButton
				{ ...defaultProps }
				module="posts"
				error="Generation stopped by an error: Provider exploded."
				errorDetails={ {
					message:
						'Generation stopped by an error: Provider exploded.',
					code: 'fakerpress_generation_failed',
					status: 500,
					request: { offset: 5 },
					response: { code: 'fakerpress_generation_failed' },
					warnings: [],
					runId: null,
					batches: [
						{
							generated: 3,
							time: 0.4,
							request: { offset: 0 },
							response: {
								success: true,
								data: {
									generated: 3,
									failed: 2,
									errors: [
										{
											code: 'db_insert_error',
											message:
												'Could not insert post into the database.',
										},
										{
											code: 'db_insert_error',
											message:
												'Could not insert post into the database.',
										},
									],
								},
							},
						},
					],
					finishedAt: '2026-10-18T14:00:01.000Z',
				} }
			/>
		);

		await user.click( screen.getByRole( 'button', { name: /details/i } ) );
		const dialog = screen.getByRole( 'dialog' );
		expect( dialog ).toHaveTextContent( 'Generation failed' );
		expect( dialog ).toHaveTextContent( '2 items failed' );
		expect( dialog ).toHaveTextContent(
			'Could not insert post into the database.db_insert_error× 2'
		);
	} );

	it( 'lists what the request left out next to the result, one line each', () => {
		const { container } = render(
			<GenerateButton
				{ ...defaultProps }
				results={ {
					...results,
					warnings: [
						{
							code: 'fakerpress_post_type_not_allowed',
							message:
								'Skipped post type "product": you can\'t create and publish Products.',
							data: { field: 'post_types', value: 'product' },
						},
						{
							code: 'fakerpress_author_not_allowed',
							message:
								'Skipped author 5: you can only generate content as yourself.',
							data: { field: 'author', value: 5 },
						},
					],
				} }
			/>
		);

		const notice = container.querySelector(
			'[data-warnings="warning"]'
		) as HTMLElement;

		expect( notice ).toHaveAttribute( 'role', 'alert' );
		expect(
			within( notice ).getByText(
				'Some values in your request were left out'
			)
		).toBeInTheDocument();
		expect(
			within( notice ).getByText(
				'Skipped post type "product": you can\'t create and publish Products.'
			)
		).toBeInTheDocument();
		expect(
			within( notice ).getByText(
				'Skipped author 5: you can only generate content as yourself.'
			)
		).toBeInTheDocument();
		// The result itself is still a success.
		expect( screen.getByRole( 'status' ) ).toHaveAttribute(
			'data-status',
			'success'
		);
	} );

	it( 'shows no notice when nothing was left out', () => {
		const { container } = render(
			<GenerateButton { ...defaultProps } results={ results } />
		);

		expect(
			container.querySelector( '[data-warnings]' )
		).not.toBeInTheDocument();
	} );

	it( 'lists what a refused request left out, as an error', () => {
		const message =
			'Nothing was generated: none of the taxonomies in the request can be used. Skipped taxonomy "tgas": it does not exist.';
		const { container } = render(
			<GenerateButton
				{ ...defaultProps }
				error={ message }
				errorDetails={ {
					message,
					code: 'fakerpress_no_taxonomy',
					status: 400,
					request: { taxonomies: 'tgas' },
					response: null,
					warnings: [
						{
							code: 'fakerpress_unknown_taxonomy',
							message:
								'Skipped taxonomy "tgas": it does not exist.',
							data: { field: 'taxonomies', value: 'tgas' },
						},
					],
					runId: null,
					batches: [],
					finishedAt: '2026-10-18T14:00:01.000Z',
				} }
			/>
		);

		const notice = container.querySelector(
			'[data-warnings="error"]'
		) as HTMLElement;

		expect(
			within( notice ).getByText(
				'Nothing in your request could be used'
			)
		).toBeInTheDocument();
		expect(
			within( notice ).getByText(
				'Skipped taxonomy "tgas": it does not exist.'
			)
		).toBeInTheDocument();
	} );

	it( 'keeps the warnings as warnings when a later batch fails', () => {
		const { container } = render(
			<GenerateButton
				{ ...defaultProps }
				error="Server error"
				errorDetails={ {
					message: 'Server error',
					code: null,
					status: 500,
					request: null,
					response: null,
					warnings: [
						{
							code: 'fakerpress_unknown_post_type',
							message:
								'Skipped post type "prodcut": it does not exist.',
							data: { field: 'post_types', value: 'prodcut' },
						},
					],
					runId: null,
					batches: [
						{
							generated: 15,
							time: 1,
							request: {},
							response: {},
						},
					],
					finishedAt: '2026-10-18T14:00:01.000Z',
				} }
			/>
		);

		expect(
			container.querySelector( '[data-warnings="error"]' )
		).not.toBeInTheDocument();
		expect(
			within(
				container.querySelector(
					'[data-warnings="warning"]'
				) as HTMLElement
			).getByText( 'One value in your request was left out' )
		).toBeInTheDocument();
	} );

	it( 'dismisses the result', async () => {
		const user = userEvent.setup();
		const onDismiss = jest.fn();
		render(
			<GenerateButton
				{ ...defaultProps }
				results={ results }
				onDismiss={ onDismiss }
			/>
		);

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );
		expect( onDismiss ).toHaveBeenCalled();
	} );
} );
