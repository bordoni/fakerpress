/**
 * Keeps the readme.txt changelog under the WordPress.org limit and the full history in CHANGELOG.md.
 *
 * WordPress.org truncates a Changelog section longer than 5,000 words, so readme.txt keeps the newest
 * whole versions that fit in WORD_BUDGET and points at CHANGELOG.md, which holds every version.
 * readme.txt stays the place to write a version's entry: its text replaces that version in CHANGELOG.md.
 */

/** Words the readme.txt changelog may use, below WordPress.org's 5,000 to leave room for how it counts. */
export const WORD_BUDGET = 4000;

export const CHANGELOG_URL =
	'https://github.com/bordoni/fakerpress/blob/main/CHANGELOG.md';

export const POINTER = `Older versions are listed in [CHANGELOG.md](${ CHANGELOG_URL }).`;

const MD_HEADER =
	'# Changelog\n\nEvery FakerPress release. The changelog in `readme.txt`, which WordPress.org shows, keeps only the newest ones.\n';

export interface Version {
	key: string;
	title: string;
	body: string;
}

export const countWords = ( text: string ): number =>
	text.split( /\s+/ ).filter( Boolean ).length;

const VERSION_HEADER = /^= (.+) =\s*$/;

const render = ( v: Version ): string => `= ${ v.title } =\n\n${ v.body }`;

const versionKey = ( title: string ): string =>
	title.split( /&mdash;| - / )[ 0 ].trim();

function parseVersions( text: string, header: RegExp ): Version[] {
	const versions: Version[] = [];
	let current: Version | null = null;
	const lines: string[] = [];
	const close = () => {
		if ( current ) {
			current.body = lines.join( '\n' ).trim();
			versions.push( current );
		}
		lines.length = 0;
	};

	for ( const line of text.split( '\n' ) ) {
		const m = line.match( header );
		if ( m ) {
			close();
			current = { key: versionKey( m[ 1 ] ), title: m[ 1 ].trim(), body: '' };
			continue;
		}
		if ( current ) {
			lines.push( line );
		}
	}
	close();

	return versions;
}

/** Two entries for one version would overwrite each other, so neither file is written. */
function assertUnique( versions: Version[], file: string ): void {
	const seen = new Set< string >();
	for ( const v of versions ) {
		if ( seen.has( v.key ) ) {
			throw new Error( `${ file } lists version ${ v.key } twice.` );
		}
		seen.add( v.key );
	}
}

/** Splits readme.txt around its Changelog section. */
function splitReadme( readme: string ): { before: string; section: string; after: string } {
	const start = readme.indexOf( '== Changelog ==' );
	if ( start < 0 ) {
		throw new Error( 'readme.txt has no "== Changelog ==" section.' );
	}
	const bodyStart = start + '== Changelog =='.length;
	const next = readme.slice( bodyStart ).search( /^== .+ ==\s*$/m );
	const end = next < 0 ? readme.length : bodyStart + next;

	return { before: readme.slice( 0, start ), section: readme.slice( bodyStart, end ), after: readme.slice( end ) };
}

/**
 * Returns the new readme.txt and CHANGELOG.md.
 *
 * @param readme    Current readme.txt.
 * @param changelog Current CHANGELOG.md, empty when it does not exist yet.
 * @param budget    Words the readme.txt changelog may use.
 */
export function syncChangelog(
	readme: string,
	changelog: string,
	budget: number = WORD_BUDGET
): { readme: string; changelog: string; kept: number; total: number } {
	readme = readme.replace( /\r\n?/g, '\n' );
	const { before, section, after } = splitReadme( readme );
	// The pointer this writes is dropped wherever it sits, so a new version added above it doesn't take it in.
	const lines = section.split( '\n' ).filter( ( line ) => line.trim() !== POINTER );
	const first = lines.findIndex( ( line ) => VERSION_HEADER.test( line ) );
	if ( first < 0 ) {
		throw new Error( 'The readme.txt changelog lists no version.' );
	}
	// Anything else before the first version, such as a heading missing a space, would be lost.
	const stray = lines.slice( 0, first ).find( ( line ) => line.trim() !== '' );
	if ( stray !== undefined ) {
		throw new Error( `readme.txt changelog has text before its first version: "${ stray.trim() }". Write it as "= <version> &mdash; <date> =".` );
	}
	const recent = parseVersions( lines.join( '\n' ), VERSION_HEADER );

	const archived = parseVersions( changelog.replace( /\r\n?/g, '\n' ), /^## (.+)$/ );
	assertUnique( recent, 'readme.txt' );
	assertUnique( archived, 'CHANGELOG.md' );

	// readme.txt's text wins and a version CHANGELOG.md already has keeps its place there.
	const byKey = new Map( recent.map( ( v ) => [ v.key, v ] ) );
	const archivedKeys = new Set( archived.map( ( v ) => v.key ) );
	const all = archived.map( ( v ) => byKey.get( v.key ) ?? v );
	// A new version goes right above the version readme.txt lists after it, or below the one before it.
	for ( let i = recent.length - 1; i >= 0; i-- ) {
		if ( archivedKeys.has( recent[ i ].key ) ) {
			continue;
		}
		const next = recent[ i + 1 ];
		const prev = recent.slice( 0, i ).reverse().find( ( v ) => archivedKeys.has( v.key ) );
		const at = next ? all.findIndex( ( v ) => v.key === next.key ) : prev ? all.findIndex( ( v ) => v.key === prev.key ) + 1 : 0;
		all.splice( at, 0, recent[ i ] );
	}

	// Whole versions only, newest first.
	let words = countWords( POINTER );
	const keep: Version[] = [];
	for ( const v of all ) {
		words += countWords( render( v ) );
		if ( words > budget ) {
			break;
		}
		keep.push( v );
	}
	if ( ! keep.length ) {
		throw new Error( `The ${ all[ 0 ].key } changelog entry alone is over ${ budget } words: shorten it.` );
	}

	const entries = keep.map( render ).join( '\n\n' );

	return {
		readme: `${ before }== Changelog ==\n\n${ POINTER }\n\n${ entries }\n\n${ after.trimStart() }`,
		changelog: `${ MD_HEADER }\n${ all.map( ( v ) => `## ${ v.title }\n\n${ v.body }\n` ).join( '\n' ) }`,
		kept: keep.length,
		total: all.length,
	};
}
