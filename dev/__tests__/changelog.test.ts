import { describe, expect, test } from 'bun:test';
import { countWords, POINTER, syncChangelog } from '../src/changelog';
import { readmeToMarkdown } from '../src/readme-to-markdown';

const readme = ( entries: string ) =>
	`=== FakerPress ===\nStable tag: 0.1.0\n\nShort description.\n\n== Description ==\n\nText.\n\n== Changelog ==\n\n${ entries }\n\n== Upgrade Notice ==\n\n= 0.3.0 =\nNotice.\n`;
const v = ( n: string, words: number ) =>
	`= ${ n } &mdash; 1 of May 2026 =\n\n* Fix - ${ Array( words ).fill( 'word' ).join( ' ' ) }`;

describe( 'syncChangelog', () => {
	test( 'keeps the newest whole versions under the budget and moves all of them to CHANGELOG.md', () => {
		const out = syncChangelog( readme( [ v( '0.3.0', 40 ), v( '0.2.0', 40 ), v( '0.1.0', 40 ) ].join( '\n\n' ) ), '', 110 );

		expect( out.kept ).toBe( 2 );
		expect( out.readme ).toContain( '= 0.2.0 &mdash;' );
		expect( out.readme ).not.toContain( '= 0.1.0 &mdash;' );
		expect( out.readme ).toContain( POINTER );
		expect( out.readme ).toContain( '== Upgrade Notice ==\n\n= 0.3.0 =\nNotice.' );
		expect( out.changelog.match( /^## /gm ) ).toHaveLength( 3 );
		const section = out.readme.split( '== Changelog ==' )[ 1 ].split( '== Upgrade Notice ==' )[ 0 ];
		expect( countWords( section ) ).toBeLessThanOrEqual( 110 );
	} );

	test( 'is stable once synced, and a new version pushes the oldest kept one out', () => {
		const first = syncChangelog( readme( [ v( '0.2.0', 40 ), v( '0.1.0', 40 ) ].join( '\n\n' ) ), '', 110 );
		const again = syncChangelog( first.readme, first.changelog, 110 );
		expect( again.readme ).toBe( first.readme );
		expect( again.changelog ).toBe( first.changelog );

		const withNew = first.readme.replace( POINTER + '\n\n', `${ POINTER }\n\n${ v( '0.3.0', 40 ) }\n\n` );
		const next = syncChangelog( withNew, first.changelog, 110 );
		expect( next.readme ).not.toContain( '= 0.1.0 &mdash;' );
		expect( next.changelog.indexOf( '## 0.3.0' ) ).toBeLessThan( next.changelog.indexOf( '## 0.2.0' ) );
		expect( next.changelog ).toContain( '## 0.1.0 &mdash; 1 of May 2026' );
	} );

	test( 'an edited entry in readme.txt replaces it in CHANGELOG.md', () => {
		const first = syncChangelog( readme( v( '0.1.0', 3 ) ), '', 110 );
		const edited = syncChangelog( first.readme.replace( 'word word word', 'changed' ), first.changelog, 110 );
		expect( edited.changelog ).toContain( '* Fix - changed' );
		expect( edited.changelog ).not.toContain( 'word word word' );
	} );

	test( 'refuses a newest version that alone is over the budget', () => {
		expect( () => syncChangelog( readme( v( '0.1.0', 500 ) ), '', 110 ) ).toThrow( 'alone is over 110 words' );
	} );

	test( 'refuses a version listed twice, so neither entry is lost', () => {
		expect( () => syncChangelog( readme( [ v( '0.1.0', 3 ), v( '0.1.0', 4 ) ].join( '\n\n' ) ), '', 110 ) ).toThrow( 'readme.txt lists version 0.1.0 twice' );
	} );

	test( 'refuses a version CHANGELOG.md lists twice', () => {
		const first = syncChangelog( readme( v( '0.1.0', 3 ) ), '', 110 );
		expect( () => syncChangelog( first.readme, first.changelog + '\n## 0.1.0 &mdash; 2 of May 2026\n\n* Fix - other\n', 110 ) ).toThrow( 'CHANGELOG.md lists version 0.1.0 twice' );
	} );

	test( 'a new version listed below an archived one keeps that order', () => {
		const first = syncChangelog( readme( [ v( '0.3.0', 3 ), v( '0.1.0', 3 ) ].join( '\n\n' ) ), '', 110 );
		const added = first.readme.replace( '= 0.1.0 &mdash;', `${ v( '0.2.0', 3 ) }\n\n= 0.1.0 &mdash;` );
		const next = syncChangelog( added, first.changelog, 110 );
		expect( next.changelog.match( /^## (\S+)/gm ) ).toEqual( [ '## 0.3.0', '## 0.2.0', '## 0.1.0' ] );
		expect( next.readme.indexOf( '= 0.3.0' ) ).toBeLessThan( next.readme.indexOf( '= 0.2.0' ) );
	} );

	test( 'new versions go on top, or below the archived version listed before them', () => {
		const archive = syncChangelog( readme( [ v( '0.3.0', 3 ), v( '0.1.0', 3 ) ].join( '\n\n' ) ), '', 110 ).changelog;
		const order = ( out: { changelog: string } ) => out.changelog.match( /^## (\S+)/gm );

		const top = syncChangelog( readme( [ v( '0.4.0', 3 ), v( '0.1.0', 3 ) ].join( '\n\n' ) ), archive, 110 );
		expect( order( top ) ).toEqual( [ '## 0.4.0', '## 0.3.0', '## 0.1.0' ] );

		const below = syncChangelog( readme( [ v( '0.3.0', 3 ), v( '0.2.0', 3 ) ].join( '\n\n' ) ), archive, 110 );
		expect( order( below ) ).toEqual( [ '## 0.3.0', '## 0.2.0', '## 0.1.0' ] );
		const again = syncChangelog( below.readme, below.changelog, 110 );
		expect( [ again.readme, again.changelog ] ).toEqual( [ below.readme, below.changelog ] );
	} );

	test( 'an archived version comes back to readme.txt unchanged when there is room again', () => {
		const original = readme( [ v( '0.3.0', 40 ), v( '0.2.0', 40 ), v( '0.1.0', 40 ) ].join( '\n\n' ) );
		const first = syncChangelog( original, '', 120 );
		expect( first.readme ).not.toContain( '= 0.1.0' );
		const shorter = first.readme.replace( /= 0\.3\.0 &mdash; 1 of May 2026 =\n\n\* Fix - [^\n]+/, '= 0.3.0 &mdash; 1 of May 2026 =\n\n* Fix - short' );
		const next = syncChangelog( shorter, first.changelog, 120 );
		expect( next.readme ).toContain( v( '0.1.0', 40 ) );
		expect( syncChangelog( next.readme, next.changelog, 120 ).readme ).toBe( next.readme );
	} );

	test( 'a correction to an archived version keeps its place in CHANGELOG.md and stays out of readme.txt', () => {
		const first = syncChangelog( readme( [ v( '0.3.0', 40 ), v( '0.2.0', 40 ), v( '0.1.0', 40 ) ].join( '\n\n' ) ), '', 110 );
		const fixed = first.readme.replace( '== Upgrade Notice ==', `= 0.1.0 &mdash; 1 of May 2026 =\n\n* Fix - corrected\n\n== Upgrade Notice ==` );
		const next = syncChangelog( fixed, first.changelog, 110 );
		expect( next.readme ).not.toContain( '= 0.1.0' );
		expect( next.readme ).toBe( first.readme );
		expect( next.changelog.indexOf( '## 0.2.0' ) ).toBeLessThan( next.changelog.indexOf( '## 0.1.0' ) );
		expect( next.changelog ).toContain( '* Fix - corrected' );
	} );
} );

describe( 'syncChangelog input checks', () => {
	test( 'counts the version headings, delimiters included, against the budget', () => {
		// Each version renders as "= 0.N.0 &mdash; 1 of May 2026 =" (8 words), "* Fix -" (3) and its 40 words.
		const entries = [ v( '0.2.0', 40 ), v( '0.1.0', 40 ) ].join( '\n\n' );
		const pointer = countWords( POINTER );
		expect( syncChangelog( readme( entries ), '', pointer + 2 * 51 ).kept ).toBe( 2 );
		expect( syncChangelog( readme( entries ), '', pointer + 2 * 51 - 1 ).kept ).toBe( 1 );
	} );

	test( 'a version added above the pointer does not take the pointer in', () => {
		const first = syncChangelog( readme( v( '0.1.0', 3 ) ), '', 110 );
		const added = first.readme.replace( '== Changelog ==\n\n', `== Changelog ==\n\n${ v( '0.2.0', 3 ) }\n\n` );
		const next = syncChangelog( added, first.changelog, 110 );
		expect( next.readme.split( POINTER ) ).toHaveLength( 2 );
		expect( next.changelog ).not.toContain( POINTER );
		expect( next.readme.indexOf( POINTER ) ).toBeLessThan( next.readme.indexOf( '= 0.2.0' ) );
	} );

	test( 'refuses text before the first version instead of dropping it', () => {
		const broken = readme( `= 0.2.0=\n\n* Fix - lost\n\n${ v( '0.1.0', 3 ) }` );
		expect( () => syncChangelog( broken, '', 110 ) ).toThrow( 'text before its first version: "= 0.2.0="' );
	} );
} );

describe( 'readme.md conversion', () => {
	test( 'keeps the changelog pointer once, before the versions', () => {
		const md = readmeToMarkdown( '/tmp/readme.txt', syncChangelog( readme( v( '0.1.0', 3 ) ), '', 110 ).readme );
		const changelog = md.split( '## Changelog ##' )[ 1 ].split( '## Upgrade Notice ##' )[ 0 ];
		expect( changelog.split( POINTER ) ).toHaveLength( 2 );
		expect( changelog.indexOf( POINTER ) ).toBeLessThan( changelog.indexOf( '### 0.1.0 &mdash; 1 of May 2026 ###' ) );
	} );

	test( 'a section that starts with a subsection gets no extra text', () => {
		const md = readmeToMarkdown( '/tmp/readme.txt', readme( v( '0.1.0', 3 ) ) );
		expect( md.split( '## Upgrade Notice ##' )[ 1 ].trim() ).toBe( '### 0.3.0 ###\nNotice.' );
	} );
} );
