import type { ChangeEvent } from 'react';
import { __ } from '@wordpress/i18n';
import { FormField } from './form-field';
import { Input } from '../ui/input';

interface SeedFieldProps {
	value: number | null;
	onChange: ( value: number | null ) => void;
}

/**
 * Optional seed field shared by every generation form. Leaving it empty keeps
 * the content random; a number lets the same settings repeat the same content.
 *
 * @param props          Field props.
 * @param props.value    Selected seed, or null for random content.
 * @param props.onChange Called with the new seed, or null when cleared.
 */
export function SeedField( { value, onChange }: SeedFieldProps ) {
	const handleChange = ( event: ChangeEvent< HTMLInputElement > ) => {
		const raw = event.target.value;

		onChange( raw === '' ? null : Number( raw ) );
	};

	return (
		<FormField
			label={ __( 'Seed', 'fakerpress' ) }
			htmlFor="seed"
			description={ __(
				'Leave empty for random content. The same seed and settings generate the same content again; images from external providers such as Picsum and Unsplash are not reproducible.',
				'fakerpress'
			) }
		>
			<Input
				id="seed"
				type="number"
				min={ 0 }
				step={ 1 }
				placeholder={ __( 'Random', 'fakerpress' ) }
				value={ value ?? '' }
				onChange={ handleChange }
				className="fp:w-64"
			/>
		</FormField>
	);
}
