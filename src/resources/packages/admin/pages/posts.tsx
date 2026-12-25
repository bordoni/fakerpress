import { useMemo, useEffect, useRef } from 'react';
import { useForm, Controller } from 'react-hook-form';
import { __ } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { useGenerateModule } from '../hooks/use-generate-module';
import { useAsyncSearch } from '../hooks/use-async-search';
import { useRestSearch } from '../hooks/use-rest-search';
import { transformPostsForm } from '../lib/transform';
import { PageLayout } from '../components/layout/page-layout';
import { FormField } from '../components/form/form-field';
import { RangeInput } from '../components/form/range-input';
import {
	ComboboxMulti,
	type ComboboxOption,
} from '../components/form/combobox-multi';
import {
	DateRangeField,
	getPresetRange,
} from '../components/form/date-range-field';
import { MetaFieldRules } from '../components/form/meta-field-rules';
import { TaxonomyFieldRules } from '../components/form/taxonomy-field-rules';
import { GenerateButton } from '../components/form/generate-button';
import { LocaleField } from '../components/form/locale-field';
import { Switch } from '../components/ui/switch';
import { Label } from '../components/ui/label';
import type { MetaRule, TaxonomyRule } from '../lib/types';

interface BlockOption {
	value: string;
	label: string;
}

interface PostsFormData {
	qty: { min: number | undefined; max: number | undefined };
	date: { preset: string; start: string; end: string };
	locale: string;
	post_type: string[];
	parents: number[];
	comment_status: string[];
	authors: number[];
	use_html: boolean;
	use_blocks: boolean;
	block_align: string;
	block_color: string;
	block_drop_cap: boolean;
	content_size: { min: number | undefined; max: number | undefined };
	html_tags: string[];
	image_providers: string[];
	excerpt_size: { min: number | undefined; max: number | undefined };
	taxonomy_rules: TaxonomyRule[];
	meta: MetaRule[];
}

/**
 * Append default meta rules for the given post types to the current list.
 *
 * Defaults are added non-destructively: a default whose meta `name` already
 * exists in `current` is skipped, and existing rules are never removed or
 * overwritten. Returns the same array reference when nothing is added.
 *
 * @param current   Meta rules currently in the form.
 * @param postTypes Selected post types.
 * @param byType    Default meta rules keyed by post type.
 */
function mergeDefaultMeta(
	current: MetaRule[],
	postTypes: string[],
	byType: Record< string, MetaRule[] >
): MetaRule[] {
	const existingNames = new Set( current.map( ( rule ) => rule.name ) );
	const additions: MetaRule[] = [];

	postTypes.forEach( ( postType ) => {
		( byType[ postType ] || [] ).forEach( ( rule ) => {
			if ( existingNames.has( rule.name ) ) {
				return;
			}
			existingNames.add( rule.name );
			additions.push( { ...rule, config: { ...rule.config } } );
		} );
	} );

	return additions.length > 0 ? [ ...current, ...additions ] : current;
}

export default function PostsPage() {
	const { data, ajaxNonces } = usePageConfig();
	const {
		generate,
		isGenerating,
		progress,
		results,
		error,
		errorDetails,
		reset,
	} = useGenerateModule( 'posts' );

	const postTypeOptions: ComboboxOption[] = useMemo( () => {
		const postTypes = ( data.post_types || {} ) as Record<
			string,
			{ name: string; label: string }
		>;
		return Object.values( postTypes ).map( ( pt ) => ( {
			value: pt.name,
			label: pt.label,
		} ) );
	}, [ data.post_types ] );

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

	const commentStatusOptions: ComboboxOption[] = useMemo( () => {
		const statuses = ( data.comment_statuses || [] ) as string[];
		return statuses.map( ( s ) => ( { value: s, label: s } ) );
	}, [ data.comment_statuses ] );

	const htmlTagOptions: ComboboxOption[] = useMemo( () => {
		const tags = ( data.html_tags || [] ) as string[];
		return tags.map( ( tag ) => ( { value: tag, label: tag } ) );
	}, [ data.html_tags ] );

	const imageProviderOptions: ComboboxOption[] = useMemo( () => {
		return ( data.image_providers || [] ) as {
			value: string;
			label: string;
		}[];
	}, [ data.image_providers ] );

	const blockSetting = data.block_options as
		| {
				aligns?: string[];
				colors?: BlockOption[];
		  }
		| undefined;

	const blockAlignOptions: ComboboxOption[] = useMemo( () => {
		const aligns = blockSetting?.aligns || [ 'center', 'wide', 'full' ];
		return aligns.map( ( align ) => ( {
			value: align,
			label: align,
		} ) );
	}, [ blockSetting ] );

	const blockColorOptions: ComboboxOption[] = useMemo( () => {
		return blockSetting?.colors || [];
	}, [ blockSetting ] );

	const defaultMetaByType = useMemo< Record< string, MetaRule[] > >( () => {
		const postTypes = ( data.post_types || {} ) as Record<
			string,
			{ name: string; default_meta?: MetaRule[] }
		>;
		const map: Record< string, MetaRule[] > = {};
		Object.values( postTypes ).forEach( ( pt ) => {
			map[ pt.name ] = pt.default_meta || [];
		} );
		return map;
	}, [ data.post_types ] );

	const defaultPostTypes = useMemo( () => {
		return postTypeOptions
			.filter( ( o ) => o.value === 'post' )
			.map( ( o ) => o.value );
	}, [ postTypeOptions ] );

	const defaultMeta = useMemo( () => {
		return mergeDefaultMeta( [], defaultPostTypes, defaultMetaByType );
	}, [ defaultPostTypes, defaultMetaByType ] );

	const defaultTaxonomyRules = useMemo< TaxonomyRule[] >( () => {
		return ( data.default_taxonomy || [] ) as TaxonomyRule[];
	}, [ data.default_taxonomy ] );

	const defaultHtmlTags = useMemo( () => {
		return ( data.html_tags || [] ) as string[];
	}, [ data.html_tags ] );

	const parentSearch = useAsyncSearch(
		'fakerpress.select2-WP_Query',
		ajaxNonces.wp_query || ''
	);
	const authorSearch = useAsyncSearch(
		'fakerpress.search_authors',
		ajaxNonces.search_authors || ''
	);
	const termSearch = useRestSearch( '/fakerpress/v1/terms/search' );

	const parentSearchOptions: ComboboxOption[] = useMemo( () => {
		return parentSearch.results.map( ( r ) => ( {
			value: String( r.id ),
			label: r.name || String( r.id ),
		} ) );
	}, [ parentSearch.results ] );

	const authorSearchOptions: ComboboxOption[] = useMemo( () => {
		return authorSearch.results.map( ( r ) => ( {
			value: String( r.id ),
			label: r.name || String( r.id ),
		} ) );
	}, [ authorSearch.results ] );

	const termSearchOptions: ComboboxOption[] = useMemo( () => {
		return termSearch.results.map( ( r ) => ( {
			value: String( r.id ),
			label: r.name || String( r.id ),
		} ) );
	}, [ termSearch.results ] );

	const defaultPreset = 'yesterday';
	const defaultDateRange = getPresetRange( defaultPreset );

	const { control, handleSubmit, watch, setValue, getValues } =
		useForm< PostsFormData >( {
			defaultValues: {
				qty: { min: 3, max: 12 },
				date: {
					preset: defaultPreset,
					start: defaultDateRange?.[ 0 ] ?? '',
					end: defaultDateRange?.[ 1 ] ?? '',
				},
				locale: 'en_US',
				post_type: defaultPostTypes,
				parents: [],
				comment_status: [ 'open' ],
				authors: [],
				use_html: true,
				use_blocks: false,
				block_align: '',
				block_color: '',
				block_drop_cap: false,
				content_size: { min: 1, max: 5 },
				html_tags: defaultHtmlTags,
				image_providers: [],
				excerpt_size: { min: 1, max: 3 },
				taxonomy_rules: defaultTaxonomyRules,
				meta: defaultMeta,
			},
		} );

	const useHtml = watch( 'use_html' );
	const useBlocks = watch( 'use_blocks' );
	const selectedPostTypes = watch( 'post_type' );

	// Append a post type's default meta rules when it is newly selected.
	const prevPostTypesRef = useRef< string[] >( defaultPostTypes );
	useEffect( () => {
		const added = selectedPostTypes.filter(
			( pt ) => ! prevPostTypesRef.current.includes( pt )
		);
		prevPostTypesRef.current = selectedPostTypes;

		if ( added.length === 0 ) {
			return;
		}

		const current = getValues( 'meta' );
		const merged = mergeDefaultMeta( current, added, defaultMetaByType );

		if ( merged !== current ) {
			setValue( 'meta', merged );
		}
	}, [ selectedPostTypes, defaultMetaByType, getValues, setValue ] );

	const onSubmit = ( formData: PostsFormData ) => {
		reset();
		generate(
			transformPostsForm( {
				...formData,
				block_options: {
					align: formData.block_align || undefined,
					textColor: formData.block_color || undefined,
					dropCap: formData.block_drop_cap || undefined,
				},
			} )
		);
	};

	return (
		<PageLayout title={ __( 'Generate Posts', 'fakerpress' ) }>
			<form onSubmit={ handleSubmit( onSubmit ) }>
				<Controller
					name="qty"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Quantity', 'fakerpress' ) }
							description={ __(
								'How many posts to generate. Use both fields to randomize within the given range.',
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
					name="date"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Date', 'fakerpress' ) }
							description={ __(
								'Choose the range for the post dates.',
								'fakerpress'
							) }
						>
							<DateRangeField
								value={ field.value }
								onChange={ field.onChange }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="locale"
					control={ control }
					render={ ( { field } ) => (
						<LocaleField
							value={ field.value }
							onChange={ field.onChange }
						/>
					) }
				/>

				<Controller
					name="post_type"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Post Type', 'fakerpress' ) }
							description={ __(
								'Select which post types to generate.',
								'fakerpress'
							) }
						>
							<ComboboxMulti
								value={ field.value }
								onChange={ field.onChange }
								options={ postTypeOptions }
								placeholder={ __(
									'Select post types…',
									'fakerpress'
								) }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="parents"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Parent Posts', 'fakerpress' ) }
							description={ __(
								'Optionally assign generated posts as children of these posts.',
								'fakerpress'
							) }
						>
							<ComboboxMulti
								value={ field.value.map( String ) }
								onChange={ ( vals ) =>
									field.onChange( vals.map( Number ) )
								}
								placeholder={ __(
									'Search for posts…',
									'fakerpress'
								) }
								onSearch={ parentSearch.search }
								searchResults={ parentSearchOptions }
								isSearching={ parentSearch.isSearching }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="comment_status"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Comment Status', 'fakerpress' ) }
							description={ __(
								'Whether comments are open or closed on generated posts.',
								'fakerpress'
							) }
						>
							<ComboboxMulti
								value={ field.value }
								onChange={ field.onChange }
								options={ commentStatusOptions }
								placeholder={ __(
									'Select comment status…',
									'fakerpress'
								) }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="authors"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Author', 'fakerpress' ) }
							description={ __(
								'Assign generated posts to these authors. Leave empty to use random users.',
								'fakerpress'
							) }
						>
							<ComboboxMulti
								value={ field.value.map( String ) }
								onChange={ ( vals ) =>
									field.onChange( vals.map( Number ) )
								}
								placeholder={ __(
									'Search for authors…',
									'fakerpress'
								) }
								onSearch={ authorSearch.search }
								searchResults={ authorSearchOptions }
								isSearching={ authorSearch.isSearching }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="use_html"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Use HTML', 'fakerpress' ) }
							description={ __(
								'When enabled, post content will include HTML markup. Native blocks replace this mode when both are on.',
								'fakerpress'
							) }
						>
							<div className="fp:flex fp:items-center fp:gap-2">
								<Switch
									id="use_html"
									checked={ field.value }
									disabled={ useBlocks }
									onCheckedChange={ field.onChange }
								/>
								<Label
									htmlFor="use_html"
									className="fp:text-sm"
								>
									{ __(
										'Enable HTML in post content',
										'fakerpress'
									) }
								</Label>
							</div>
						</FormField>
					) }
				/>

				<Controller
					name="use_blocks"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __(
								'Native Blocks (Gutenberg)',
								'fakerpress'
							) }
							description={ __(
								'Generate paragraph, heading, list, quote, separator and more blocks that open as stock blocks in the block editor instead of Classic blocks.',
								'fakerpress'
							) }
						>
							<div className="fp:flex fp:items-center fp:gap-2">
								<Switch
									id="use_blocks"
									checked={ field.value }
									onCheckedChange={ field.onChange }
								/>
								<Label
									htmlFor="use_blocks"
									className="fp:text-sm"
								>
									{ __(
										'Generate content as native editor blocks',
										'fakerpress'
									) }
								</Label>
							</div>
						</FormField>
					) }
				/>

				{ useBlocks && (
					<>
						<FormField
							label={ __( 'Block Alignment', 'fakerpress' ) }
							description={ __(
								'Optional alignment class for generated image and text blocks.',
								'fakerpress'
							) }
						>
							<Controller
								name="block_align"
								control={ control }
								render={ ( { field } ) => (
									<ComboboxMulti
										value={
											field.value ? [ field.value ] : []
										}
										onChange={ ( values ) =>
											field.onChange( values[ 0 ] || '' )
										}
										options={ blockAlignOptions }
										placeholder={ __(
											'Any (default)',
											'fakerpress'
										) }
									/>
								) }
							/>
						</FormField>

						<FormField
							label={ __( 'Block Text Color', 'fakerpress' ) }
							description={ __(
								'Theme palette color for generated paragraphs, headings and quotes.',
								'fakerpress'
							) }
						>
							<Controller
								name="block_color"
								control={ control }
								render={ ( { field } ) => (
									<ComboboxMulti
										value={
											field.value ? [ field.value ] : []
										}
										onChange={ ( values ) =>
											field.onChange( values[ 0 ] || '' )
										}
										options={ blockColorOptions }
										placeholder={ __(
											'Theme default (no color)',
											'fakerpress'
										) }
									/>
								) }
							/>
						</FormField>

						<FormField
							label={ __( 'Drop Cap', 'fakerpress' ) }
							description={ __(
								'Adds a large first letter to generated paragraphs.',
								'fakerpress'
							) }
						>
							<div className="fp:flex fp:items-center fp:gap-2">
								<Controller
									name="block_drop_cap"
									control={ control }
									render={ ( { field } ) => (
										<Switch
											id="block_drop_cap"
											checked={ field.value }
											onCheckedChange={ field.onChange }
										/>
									) }
								/>
								<Label
									htmlFor="block_drop_cap"
									className="fp:text-sm"
								>
									{ __(
										'Enable drop cap for paragraphs',
										'fakerpress'
									) }
								</Label>
							</div>
						</FormField>
					</>
				) }

				<Controller
					name="content_size"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Content Size', 'fakerpress' ) }
							description={ __(
								'Number of paragraphs in post content.',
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
								min={ 0 }
							/>
						</FormField>
					) }
				/>

				{ ( useHtml || useBlocks ) && (
					<Controller
						name="html_tags"
						control={ control }
						render={ ( { field } ) => (
							<FormField
								label={ __( 'HTML Tags', 'fakerpress' ) }
								description={ __(
									'HTML elements that can appear in generated post content.',
									'fakerpress'
								) }
							>
								<ComboboxMulti
									value={ field.value }
									onChange={ field.onChange }
									options={ htmlTagOptions }
									placeholder={ __(
										'Select HTML tags…',
										'fakerpress'
									) }
									allowCreate
								/>
							</FormField>
						) }
					/>
				) }

				{ ( useHtml || useBlocks ) && (
					<Controller
						name="image_providers"
						control={ control }
						render={ ( { field } ) => (
							<FormField
								label={ __( 'Image Providers', 'fakerpress' ) }
								description={ __(
									'Providers for images embedded in HTML content.',
									'fakerpress'
								) }
							>
								<ComboboxMulti
									value={ field.value }
									onChange={ field.onChange }
									options={ imageProviderOptions }
									placeholder={ __(
										'Select image providers…',
										'fakerpress'
									) }
								/>
							</FormField>
						) }
					/>
				) }

				<Controller
					name="excerpt_size"
					control={ control }
					render={ ( { field } ) => (
						<FormField
							label={ __( 'Excerpt Size', 'fakerpress' ) }
							description={ __(
								'Number of sentences in the post excerpt.',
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
								min={ 0 }
							/>
						</FormField>
					) }
				/>

				<Controller
					name="taxonomy_rules"
					control={ control }
					render={ ( { field } ) => (
						<TaxonomyFieldRules
							value={ field.value }
							onChange={ field.onChange }
							taxonomyOptions={ taxonomyOptions }
							onSearchTerms={ ( query, taxonomies ) =>
								termSearch.search( query, { taxonomies } )
							}
							termSearchResults={ termSearchOptions }
							isSearchingTerms={ termSearch.isSearching }
							description={ __(
								'Use the fields below to configure the rules for the Taxonomy and Terms selected',
								'fakerpress'
							) }
						/>
					) }
				/>

				<Controller
					name="meta"
					control={ control }
					render={ ( { field } ) => (
						<MetaFieldRules
							value={ field.value }
							onChange={ field.onChange }
							providerOptions={ imageProviderOptions }
							description={ __(
								'Use the fields below to configure a set of rules for your generated Posts',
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
					module="posts"
					onDismiss={ reset }
				/>
			</form>
		</PageLayout>
	);
}
