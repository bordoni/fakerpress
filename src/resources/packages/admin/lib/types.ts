/**
 * Shared TypeScript types for the FakerPress admin interface.
 */

/**
 * Configuration data passed from PHP via wp_localize_script.
 */
export interface PageConfig {
	page: string;
	restRoot: string;
	restNonce: string;
	/** Nonce for form POSTs to this view (`fakerpress.request.<view>`), checked by `check_admin_referer()`. */
	requestNonce: string;
	ajaxUrl: string;
	ajaxNonces: Record< string, string >;
	data: Record< string, unknown >;
}

/**
 * One labelled fact about a generated item, e.g. { label: 'Status', value: 'Published' }.
 */
export interface GeneratedItemSummary {
	label: string;
	value: string;
}

/**
 * A generated item as the generate endpoints describe it.
 */
export interface GeneratedItem {
	id: number;
	title: string;
	type: string;
	status: string | null;
	date: string | null;
	summary: GeneratedItemSummary[];
	edit_url: string | null;
	view_url: string | null;
	thumbnail: string | null;
	details: Record< string, unknown >;
}

/**
 * An item that failed to save, as the generate endpoints report it.
 */
export interface GenerateItemError {
	code: string;
	message: string;
}

/**
 * A meta key whose generated values were not saved, as the generate endpoints report it.
 */
export interface GenerateMetaSkipped {
	key: string;
	message: string;
	count: number;
}

/**
 * A value the request asked for and the generator left out, as the generate endpoints report it.
 */
export interface GenerateWarning {
	code: string;
	message: string;
	data?: { field?: string; value?: string | number };
}

/**
 * One request/response round trip of a generate run.
 */
export interface GenerateBatch {
	generated: number;
	time: number;
	request: Record< string, unknown >;
	response: unknown;
}

/**
 * Result of a whole generate run, across every batch.
 */
export interface GenerateResult {
	generated: number;
	failed: number;
	errors: GenerateItemError[];
	metaSkipped: GenerateMetaSkipped[];
	/** What the request asked for and was left out, once each across every batch. */
	warnings: GenerateWarning[];
	ids: number[];
	links: ( string | number )[];
	time: number;
	items: GeneratedItem[];
	listUrl: string | null;
	runId: string | null;
	batches: GenerateBatch[];
	finishedAt: string;
}

/**
 * A failed generate run.
 */
export interface GenerateError {
	message: string;
	code: string | null;
	status: number | null;
	request: Record< string, unknown > | null;
	response: unknown;
	/** What was left out: of the earlier batches, and of the request that was refused. */
	warnings: GenerateWarning[];
	runId: string | null;
	/** How many items the batch that failed had saved. */
	saved?: number;
	batches: GenerateBatch[];
	finishedAt: string;
}

/**
 * REST API response from a generate endpoint.
 */
export interface GenerateResponse {
	generated: number;
	failed?: number;
	errors?: GenerateItemError[];
	meta_skipped?: GenerateMetaSkipped[];
	warnings?: GenerateWarning[];
	ids: number[];
	links: ( string | number )[] | Record< number, string | number >;
	time: number;
	run_id?: string;
	is_capped: boolean;
	total: number;
	offset?: number;
	items?: GeneratedItem[];
	list_url?: string | null;
}

/**
 * How many items of one kind a run has, and the WordPress list filtered to them.
 */
export interface RunItems {
	type: string;
	subtype: string;
	label: string;
	count: number;
	url: string | null;
}

/**
 * What a run has on the site, from the run items endpoint.
 */
export interface RunContents {
	run_id: string;
	total: number;
	can_undo: boolean;
	items: RunItems[];
}

/**
 * Items an undo kept for the same reason.
 */
export interface RunKept {
	type: string;
	reason: string;
	message: string;
	ids: number[];
}

/**
 * Response from one undo batch.
 */
export interface RunUndoBatch {
	done: boolean;
	next: { type: string; before: number } | null;
	deleted: Record< string, number >;
	kept: RunKept[];
}

/**
 * Counts of the content FakerPress generated, from the erase status endpoint.
 */
export interface EraseStatus {
	counts: Record< string, number >;
	total: number;
}

/**
 * Where an erase run resumes when one request runs out of its scan budget.
 */
export interface EraseCursor {
	module: string;
	offset: number;
}

/**
 * Result for one module in an erase batch.
 */
export interface EraseBatchLine {
	type: string;
	deleted: number;
	kept: number;
	unconfirmed: number;
	kept_ids: number[];
	unconfirmed_ids: number[];
	failed: number;
	failed_ids: number[];
}

/**
 * Response from one erase batch.
 */
export interface EraseBatchResult {
	done: boolean;
	next: EraseCursor | null;
	batch: EraseBatchLine[];
	deleted: number;
	kept: number;
	unconfirmed: number;
	failed: number;
}

/**
 * Search result from an AJAX endpoint.
 */
export interface SearchResult {
	id: number | string;
	value: number | string;
	name: string;
	[ key: string ]: unknown;
}

/**
 * AJAX search response shape.
 */
export interface AjaxSearchResponse {
	status: boolean;
	message: string;
	results: SearchResult[];
	more: boolean;
}

/**
 * Range value with min and max.
 */
export interface RangeValue {
	min: number | undefined;
	max: number | undefined;
}

/**
 * Date range value.
 */
export interface DateRange {
	preset: string;
	start: string;
	end: string;
}

/**
 * Meta field rule.
 */
export interface MetaRule {
	type: string;
	name: string;
	weight?: number;
	config: Record< string, unknown >;
}

/**
 * Taxonomy field rule.
 */
export interface TaxonomyRule {
	taxonomies: string[];
	terms: ( string | number )[];
	rate: number;
	qty: RangeValue;
}

/**
 * Taxonomy object from WordPress.
 */
export interface WPTaxonomy {
	name: string;
	label: string;
	labels: Record< string, string >;
	public: boolean;
	hierarchical: boolean;
}

/**
 * Post type object from WordPress.
 */
export interface WPPostType {
	name: string;
	label: string;
	labels: Record< string, string >;
	public: boolean;
	hierarchical: boolean;
	default_meta?: MetaRule[];
}

/**
 * One named generation preset the current user saved for a module.
 */
export interface GenerationPreset {
	id: string;
	module: string;
	name: string;
	settings: Record< string, unknown >;
}

/**
 * Envelope wrapping the list endpoints' `data` payload.
 */
export interface PresetListPayload {
	presets: GenerationPreset[];
}

/**
 * Envelope wrapping the save endpoint's `data` payload.
 */
export interface PresetSavePayload {
	preset: GenerationPreset;
}

/**
 * Module slugs presets can be saved for.
 */
export type PresetModule =
	| 'posts'
	| 'users'
	| 'terms'
	| 'comments'
	| 'attachments';
