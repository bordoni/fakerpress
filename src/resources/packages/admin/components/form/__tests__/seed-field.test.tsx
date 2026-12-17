import { fireEvent, render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { SeedField } from '../seed-field';

describe( 'SeedField', () => {
	it( 'shows the label, the random placeholder and the help text', () => {
		render( <SeedField value={ null } onChange={ jest.fn() } /> );

		expect(
			screen.getByText( 'Seed', { selector: '[data-slot="label"]' } )
		).toBeInTheDocument();

		const input = screen.getByRole( 'spinbutton' );

		expect( input ).toHaveValue( null );
		expect( input ).toHaveAttribute( 'placeholder', 'Random' );
		expect( input ).toHaveAttribute( 'min', '0' );
		expect(
			screen.getByText( /Picsum and Unsplash/ )
		).toBeInTheDocument();
	} );

	it( 'shows the current seed', () => {
		render( <SeedField value={ 42 } onChange={ jest.fn() } /> );

		expect( screen.getByRole( 'spinbutton' ) ).toHaveValue( 42 );
	} );

	it( 'reports a number, zero included, and null when cleared', () => {
		const onChange = jest.fn();

		const { rerender } = render(
			<SeedField value={ null } onChange={ onChange } />
		);

		fireEvent.change( screen.getByRole( 'spinbutton' ), {
			target: { value: '42' },
		} );
		expect( onChange ).toHaveBeenLastCalledWith( 42 );

		rerender( <SeedField value={ 42 } onChange={ onChange } /> );
		fireEvent.change( screen.getByRole( 'spinbutton' ), {
			target: { value: '0' },
		} );
		expect( onChange ).toHaveBeenLastCalledWith( 0 );

		rerender( <SeedField value={ 0 } onChange={ onChange } /> );
		fireEvent.change( screen.getByRole( 'spinbutton' ), {
			target: { value: '' },
		} );
		expect( onChange ).toHaveBeenLastCalledWith( null );
	} );
} );
