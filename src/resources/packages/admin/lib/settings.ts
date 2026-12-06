/**
 * Merging stored preset settings with a page's default form values.
 *
 * A stored preset is a complete snapshot of the form. Defaults only matter for
 * top-level fields the preset does not have at all (e.g. a field introduced in a
 * later plugin version); within an object the preset does have, keys that are
 * absent are deliberately unset. For example a saved `{ qty: { min: 7 } }` means
 * "no maximum", so loading must not fill `max` back in from the default of 12.
 *
 * The merge is type-checked field by field so a malformed stored payload cannot
 * crash the form: a field whose stored shape is not compatible with its default
 * (a string where an array should be, an array whose items have the wrong type,
 * and so on) falls back to its default.
 */

function isPlainObject( value: unknown ): value is Record< string, unknown > {
	return !! value && typeof value === 'object' && ! Array.isArray( value );
}

/**
 * Whether a stored value matches the shape the form expects at one position.
 *
 * Arrays match arrays whose items match the first default item (if any). Plain
 * objects match plain objects whose stored keys each pass the same check
 * against their default at that key. `undefined` defaults accept any value,
 * because they represent an optional field with no specified shape.
 *
 * @param defaults Default shape at this position.
 * @param saved    Stored value to compare.
 */
function compatible( defaults: unknown, saved: unknown ): boolean {
	if ( defaults === undefined ) {
		return true;
	}

	if ( Array.isArray( defaults ) ) {
		if ( ! Array.isArray( saved ) ) {
			return false;
		}
		if ( defaults.length === 0 ) {
			return true;
		}
		const element = defaults[ 0 ];
		return saved.every( ( item ) => compatible( element, item ) );
	}

	if ( isPlainObject( defaults ) ) {
		if ( ! isPlainObject( saved ) ) {
			return false;
		}
		return Object.keys( saved ).every( ( key ) =>
			compatible( defaults[ key ], saved[ key ] )
		);
	}

	if ( defaults === null ) {
		return saved === null;
	}

	return typeof saved === typeof defaults;
}

/**
 * Merge saved preset settings over form defaults, falling back on mismatches.
 *
 * Only top-level keys missing from the saved preset are filled from defaults.
 * For keys the preset does carry, the stored value is kept as-is when its shape
 * matches the default, and replaced by the default when it does not. Nested
 * objects are not padded with default keys, so a cleared range bound stays
 * cleared and an array of meta rules is not padded with extra rules.
 *
 * @param defaults Default form values.
 * @param saved    Stored preset settings (any shape).
 * @return A value safe to pass to `resetForm()`.
 */
export function mergeSettings< T >( defaults: T, saved: unknown ): T {
	if ( ! isPlainObject( defaults ) || ! isPlainObject( saved ) ) {
		return defaults;
	}

	const merged: Record< string, unknown > = { ...defaults };

	for ( const key of Object.keys( saved ) ) {
		const defaultValue = defaults[ key as keyof T ];
		const savedValue = saved[ key ];

		// Top-level fields the form does not know about come through unchanged.
		if ( ! ( key in ( defaults as Record< string, unknown > ) ) ) {
			merged[ key ] = savedValue;
			continue;
		}

		merged[ key ] = compatible( defaultValue, savedValue )
			? savedValue
			: defaultValue;
	}

	return merged as T;
}
