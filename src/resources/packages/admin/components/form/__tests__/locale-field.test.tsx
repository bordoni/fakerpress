import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { LocaleField } from '../locale-field';

describe( 'LocaleField', () => {
	beforeEach( () => {
		( window as any ).fakerpressPageConfig = {
			page: 'users',
			data: {
				locales: {
					en_US: 'English (United States)',
					ja_JP: 'Japanese (Japan)',
				},
			},
		};
	} );

	it( 'shows the label of the selected locale from the page data', () => {
		render( <LocaleField value="ja_JP" onChange={ jest.fn() } /> );

		expect( screen.getByText( 'Locale' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'combobox' ) ).toHaveTextContent(
			'Japanese (Japan)'
		);
	} );
} );
