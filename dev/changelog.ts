#!/usr/bin/env bun
// Moves every changelog version into CHANGELOG.md and cuts the readme.txt changelog to the newest
// whole versions that fit under WordPress.org's word limit.
//   bun run dev/changelog.ts            write both files
//   bun run dev/changelog.ts --check    exit 1 when either file would change
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { syncChangelog, WORD_BUDGET } from './src/changelog.js';

const root = join( import.meta.dir, '..' );
const readmePath = join( root, 'readme.txt' );
const changelogPath = join( root, 'CHANGELOG.md' );
const readme = readFileSync( readmePath, 'utf-8' );
const changelog = existsSync( changelogPath ) ? readFileSync( changelogPath, 'utf-8' ) : '';
const next = syncChangelog( readme, changelog );
const changed = next.readme !== readme || next.changelog !== changelog;

process.stderr.write(
	`readme.txt keeps ${ next.kept } of ${ next.total } versions (budget ${ WORD_BUDGET } words); CHANGELOG.md has all ${ next.total }.\n`
);

if ( process.argv.includes( '--check' ) ) {
	if ( changed ) {
		process.stderr.write( 'readme.txt or CHANGELOG.md is out of date: run bun run dev/changelog.ts\n' );
		process.exit( 1 );
	}
	process.exit( 0 );
}

// CHANGELOG.md first: if it can't be written, readme.txt still holds every entry.
writeFileSync( changelogPath, next.changelog );
writeFileSync( readmePath, next.readme );
