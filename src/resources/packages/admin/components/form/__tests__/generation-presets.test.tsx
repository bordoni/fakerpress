import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import userEvent from '@testing-library/user-event';
import { GenerationPresets } from '../generation-presets';

// jsdom does not implement the pointer-capture or scroll APIs Radix Select uses.
beforeAll( () => {
	Element.prototype.scrollIntoView = jest.fn();
	Element.prototype.hasPointerCapture = jest.fn().mockReturnValue( false );
	Element.prototype.releasePointerCapture = jest.fn();
	Element.prototype.setPointerCapture = jest.fn();
} );

jest.mock( '../../../hooks/use-generation-presets', () => ( {
	useGenerationPresets: jest.fn(),
} ) );

import { useGenerationPresets } from '../../../hooks/use-generation-presets';

const mockHook = useGenerationPresets as jest.MockedFunction<
	typeof useGenerationPresets
>;

const preset = {
	id: '11111111-1111-1111-1111-111111111111',
	module: 'posts',
	name: 'Seed content',
	settings: { qty: { min: 3, max: 12 }, locale: 'en_US' },
};

function hookResult(
	overrides: Partial< ReturnType< typeof useGenerationPresets > > = {}
) {
	return {
		presets: [ preset ],
		active: null,
		isLoading: false,
		isSaving: false,
		isDeleting: false,
		error: null,
		load: jest.fn(),
		save: jest.fn().mockResolvedValue( true ),
		remove: jest.fn().mockResolvedValue( true ),
		dismissError: jest.fn(),
		clearActive: jest.fn(),
		...overrides,
	};
}

describe( 'GenerationPresets', () => {
	afterEach( () => {
		jest.restoreAllMocks();
	} );
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'renders the dropdown, and applies a preset when one is picked', async () => {
		const state = hookResult();
		mockHook.mockReturnValue( state as never );

		const onLoad = jest.fn();
		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( { qty: { min: 3, max: 12 } } ) }
				onLoad={ onLoad }
			/>
		);

		expect( screen.getByText( 'Saved presets' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Choose a preset…' ) ).toBeInTheDocument();

		const user = userEvent.setup();

		// Radix Select opens on trigger click, then options are in the portal.
		await user.click(
			screen.getByRole( 'combobox', { name: /Select a preset/i } )
		);

		const option = await screen.findByRole( 'option', {
			name: 'Seed content',
		} );
		await user.click( option );

		await waitFor( () => {
			expect( state.load ).toHaveBeenCalledWith( preset.id );
		} );
		expect( onLoad ).toHaveBeenCalledWith( preset.settings );
	} );

	it( 'opens the save dialog and saves the current form values', async () => {
		const state = hookResult();
		mockHook.mockReturnValue( state as never );

		const getValues = jest.fn( () => ( { qty: { min: 9, max: 9 } } ) );

		render(
			<GenerationPresets
				module="posts"
				getValues={ getValues }
				onLoad={ jest.fn() }
			/>
		);

		fireEvent.click(
			screen.getByRole( 'button', { name: /Save preset/i } )
		);

		const nameInput = await screen.findByLabelText( 'Preset name' );
		fireEvent.change( nameInput, {
			target: { value: 'My preset' },
		} );

		fireEvent.click(
			screen.getByRole( 'button', { name: 'Save preset' } )
		);

		await waitFor( () => {
			expect( state.save ).toHaveBeenCalledWith( 'My preset', {
				qty: { min: 9, max: 9 },
			} );
		} );
	} );

	it( 'shows the delete button for the active preset and confirms', async () => {
		const state = hookResult( { active: preset as never } );
		mockHook.mockReturnValue( state as never );

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ jest.fn() }
			/>
		);

		fireEvent.click(
			screen.getByRole( 'button', { name: /Delete preset/i } )
		);

		const confirm = await screen.findByRole( 'button', {
			name: 'Delete preset',
		} );
		fireEvent.click( confirm );

		await waitFor( () => {
			expect( state.remove ).toHaveBeenCalled();
		} );
	} );

	it( 'labels Save "Save to preset…" and pre-fills the name for the active preset', async () => {
		const state = hookResult( { active: preset as never } );
		mockHook.mockReturnValue( state as never );

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ jest.fn() }
			/>
		);

		expect(
			screen.getByRole( 'button', { name: 'Save to preset…' } )
		).toBeInTheDocument();

		fireEvent.click(
			screen.getByRole( 'button', { name: 'Save to preset…' } )
		);

		const nameInput = await screen.findByLabelText( 'Preset name' );
		expect( nameInput ).toHaveValue( preset.name );
	} );

	it( 'disables Save until a name is entered', async () => {
		const state = hookResult();
		mockHook.mockReturnValue( state as never );

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ jest.fn() }
			/>
		);

		fireEvent.click(
			screen.getByRole( 'button', { name: /Save preset/i } )
		);

		// With the dialog open and no name typed, the submit button is disabled.
		const confirm = await screen.findByRole( 'button', {
			name: 'Save preset',
		} );
		expect( confirm ).toBeDisabled();
		expect( state.save ).not.toHaveBeenCalled();
	} );

	it( 'keeps the save dialog open with the entered name after a failed save', async () => {
		const state = hookResult( {
			save: jest.fn().mockResolvedValue( false ),
		} );
		mockHook.mockReturnValue( state as never );

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ jest.fn() }
			/>
		);

		fireEvent.click(
			screen.getByRole( 'button', { name: /Save preset/i } )
		);

		const nameInput = await screen.findByLabelText( 'Preset name' );
		fireEvent.change( nameInput, {
			target: { value: 'Seed content' },
		} );

		fireEvent.click(
			screen.getByRole( 'button', { name: 'Save preset' } )
		);

		await waitFor( () => {
			expect( state.save ).toHaveBeenCalled();
		} );

		// Dialog stays open with the entered value so the user can retry or rename.
		expect( screen.getByLabelText( 'Preset name' ) ).toBeInTheDocument();
		expect( screen.getByLabelText( 'Preset name' ) ).toHaveValue(
			'Seed content'
		);
	} );

	it( 'choosing "Choose a preset…" clears the active preset without loading settings', async () => {
		const state = hookResult( { active: preset as never } );
		mockHook.mockReturnValue( state as never );

		const onLoad = jest.fn();
		const user = userEvent.setup();

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ onLoad }
			/>
		);

		await user.click(
			screen.getByRole( 'combobox', { name: /Select a preset/i } )
		);

		const option = await screen.findByRole( 'option', {
			name: 'Choose a preset…',
		} );
		await user.click( option );

		await waitFor( () => {
			expect( state.clearActive ).toHaveBeenCalled();
		} );
		expect( onLoad ).not.toHaveBeenCalled();
	} );

	it( 'shows an error notice when the hook reports one', () => {
		const state = hookResult( {
			presets: [],
			error: 'A preset named "Seed" already exists for this module.',
		} );
		mockHook.mockReturnValue( state as never );

		render(
			<GenerationPresets
				module="posts"
				getValues={ () => ( {} ) }
				onLoad={ jest.fn() }
			/>
		);

		expect(
			screen.getByText(
				'A preset named "Seed" already exists for this module.'
			)
		).toBeInTheDocument();
	} );
} );
