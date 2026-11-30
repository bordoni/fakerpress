import { useMemo } from 'react';
import { useForm, Controller } from 'react-hook-form';
import { __ } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { useGenerateModule } from '../hooks/use-generate-module';
import { transformTermsForm } from '../lib/transform';
import { PageLayout } from '../components/layout/page-layout';
import { FormField } from '../components/form/form-field';
import { RangeInput } from '../components/form/range-input';
import {
	ComboboxMulti,
	type ComboboxOption,
} from '../components/form/combobox-multi';
import { MetaFieldRules } from '../components/form/meta-field-rules';
import { GenerateButton } from '../components/form/generate-button';
import {
	Select,
	SelectContent,
	SelectItem,
	SelectTrigger,
	SelectValue,
} from '../components/ui/select';
import type { MetaRule } from '../lib/types';

interface TermsFormData {
	qty: { min: number | undefined; max: number | undefined };
	size: { min: number | undefined; max: number | undefined };
	taxonomies: string[];
	locale: string;
	meta: MetaRule[];
}

export default function TermsPage() {
	const { data } = usePageConfig();
	const {
		generate,
		isGenerating,
		progress,
		results,
		error,
		errorDetails,
		reset,
	} = useGenerateModule( 'terms' );

	const taxonomyOptions: ComboboxOption[] = useMemo( () => {
		const taxonomies = ( data.taxonomies || {} ) as Record<
			string,
			{ name: string; label: string }
		>;
		return Object.values( taxonomies ).map( ( tax ) => ( {
			value: tax.name,
			label: tax.label,
		} ) );
	}, [ data.taxonomies ] );

	const defaultTaxonomies = useMemo( () => {
		return taxonomyOptions
			.filter( ( o ) => [ 'category', 'post_tag' ].includes( o.value ) )
			.map( ( o ) => o.value );
	}, [ taxonomyOptions ] );

	const localeOptions: ComboboxOption[] = useMemo( () => {
		const locales = ( data.locales || {} ) as Record< string, string >;
		return Object.entries( locales ).map( ( [ value, label ] ) => ( {
			value,
			label,
		} ) );
	}, [ data.locales ] );

	const { control, handleSubmit } = useForm< TermsFormData >( {
		defaultValues: {
			qty: { min: 3, max: 12 },
			size: { min: 2, max: 5 },
			taxonomies: defaultTaxonomies,
			locale: 'en_US',
			meta: [],
		},
	} );

	const onSubmit = ( formData: TermsFormData ) => {
		reset();
		generate( transformTermsForm( formData ) );
	};

	return (
		<PageLayout title={ __( 'Generate Terms', 'fakerpress' ) }>
			<form onSubmit={ handleSubmit( onSubmit ) }>
				<Controller
					name="qty"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Quantity', 'fakerpress' ) }
							description={ __(
								'How many terms to generate.',
								'fakerpress'
							) }
						>
							<RangeInput
								minValue={ field.value.min }
								maxValue={ field.value.max }
								onMinChange={ ( min ) =>
									field.onChange( { ...field.value, min } )
								}
								onMaxChange={ ( max ) =>
									field.onChange( { ...field.value, max } )
								}
								min={ 1 }
								minPlaceholder="e.g.: 3"
								maxPlaceholder="e.g.: 12"
							/>
						</FormField>
					) }
				/>

				<Controller
					name="size"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Name Size', 'fakerpress' ) }
							description={ __(
								'Number of words in the term name.',
								'fakerpress'
							) }
						>
							<RangeInput
								minValue={ field.value.min }
								maxValue={ field.value.max }
								onMinChange={ ( min ) =>
									field.onChange( { ...field.value, min } )
								}
								onMaxChange={ ( max ) =>
									field.onChange( { ...field.value, max } )
								}
								min={ 1 }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="taxonomies"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Taxonomies', 'fakerpress' ) }
							description={ __(
								'Select which taxonomies to create terms for.',
								'fakerpress'
							) }
						>
							<ComboboxMulti
								value={ field.value }
								onChange={ field.onChange }
								options={ taxonomyOptions }
								placeholder={ __(
									'Select taxonomies…',
									'fakerpress'
								) }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="locale"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Locale', 'fakerpress' ) }
							htmlFor="locale"
							description={ __(
								'Language for generated content. Falls back to English when the locale data is unavailable.',
								'fakerpress'
							) }
						>
							<Select
								value={ field.value }
								onValueChange={ field.onChange }
							>
								<SelectTrigger id="locale" className="fp:w-64">
									<SelectValue />
								</SelectTrigger>
								<SelectContent>
									{ localeOptions.map( ( option ) => (
										<SelectItem
											key={ option.value }
											value={ option.value }
										>
											{ option.label }
										</SelectItem>
									) ) }
								</SelectContent>
							</Select>
						</FormField>
					) }
				/>

				<Controller
					name="meta"
					control={ control }
					render={ ( { field } ) => (
						<MetaFieldRules
							value={ field.value }
							onChange={ field.onChange }
							description={ __(
								'Use the fields below to configure a set of rules for your generated Terms',
								'fakerpress'
							) }
						/>
					) }
				/>

				<GenerateButton
					onClick={ handleSubmit( onSubmit ) }
					isGenerating={ isGenerating }
					progress={ progress }
					results={ results }
					error={ error }
					errorDetails={ errorDetails }
					module="terms"
					onDismiss={ reset }
				/>
			</form>
		</PageLayout>
	);
}
