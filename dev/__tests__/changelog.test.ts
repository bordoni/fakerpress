import { describe, expect, test } from 'bun:test';
import { countWords, POINTER, syncChangelog } from '../src/changelog';

const readme = ( entries: string ) =>
	`=== FakerPress ===\n\n== Description ==\n\nText.\n\n== Changelog ==\n\n${ entries }\n\n== Upgrade Notice ==\n\n= 0.3.0 =\nNotice.\n`;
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

	test( 'always keeps the newest version, even over the budget', () => {
		expect( syncChangelog( readme( v( '0.1.0', 500 ) ), '', 110 ).kept ).toBe( 1 );
	} );
} );
