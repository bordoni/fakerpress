import { __ } from '@wordpress/i18n';
import { usePageConfig } from '../../hooks/use-page-config';
import { FormField } from './form-field';
import {
	Select,
	SelectContent,
	SelectItem,
	SelectTrigger,
	SelectValue,
} from '../ui/select';

interface LocaleFieldProps {
	value: string;
	onChange: ( value: string ) => void;
}

/**
 * Locale picker shared by every generation form. The options come from the
 * `locales` page data, which only lists locales whose Faker data shipped.
 *
 * @param props          Field props.
 * @param props.value    Selected locale code.
 * @param props.onChange Called with the new locale code.
 */
export function LocaleField( { value, onChange }: LocaleFieldProps ) {
	const { data } = usePageConfig();
	const locales = ( data.locales || {} ) as Record< string, string >;

	return (
		<FormField
			label={ __( 'Locale', 'fakerpress' ) }
			htmlFor="locale"
			description={ __(
				'Names, addresses, companies and phone numbers use this language. Titles and body text stay Lorem Ipsum.',
				'fakerpress'
			) }
		>
			<Select value={ value } onValueChange={ onChange }>
				<SelectTrigger id="locale" className="fp:w-64">
					<SelectValue />
				</SelectTrigger>
				<SelectContent>
					{ Object.entries( locales ).map( ( [ code, label ] ) => (
						<SelectItem key={ code } value={ code }>
							{ label }
						</SelectItem>
					) ) }
				</SelectContent>
			</Select>
		</FormField>
	);
}
