// Usage: bun test ./.github/scripts/check-workflows.test.ts
import { describe, expect, test } from "bun:test";
import { check } from "./check-workflows";

const SHA = "d23441a48e516b6c34aea4fa41551a30e30af803";
const HASH = "f3a48382fabdd8918bf7414bd3c48d294aeb5143d7344ec6cb600079376e8899";

const workflow = ( { permissions = "permissions:\n  contents: read\n", uses = `actions/checkout@${ SHA } # v6.1.0`, run = 'echo "$TAG"' } = {} ) => `
name: Example
on: push
${ permissions }
jobs:
  build:
    runs-on: ubuntu-latest
    steps:
      - uses: ${ uses }
      - name: Say
        env:
          TAG: \${{ github.ref_name }}
        run: ${ run }
`;
const download = "test -f ./bin/tool.phar || curl -o bin/tool.phar -L https://example.com/tool.phar";
const verify = ( tail = " --" ) => `@php -r "if ( hash_file( 'sha256', 'bin/tool.phar' ) !== '${ HASH }' ) { fwrite( STDERR, 'bad' . PHP_EOL ); exit( 1 ); }"${ tail }`;

describe( "check", () => {
	test( "accepts a workflow and a download that follow the rules", () => {
		expect( check( { "ok.yml": workflow() }, { tool: [ download, verify(), "@php bin/tool.phar" ] } ) ).toEqual( [] );
	} );

	test( "accepts a workflow in the same repository", () => {
		expect( check( { "ok.yml": workflow( { uses: "./.github/workflows/zip.yml" } ) }, {} ) ).toEqual( [] );
	} );

	test.each( [
		[ "a tag", "actions/checkout@v6" ],
		[ "a branch", "actions/checkout@main" ],
		[ "a short sha", "actions/checkout@d23441a # v6.1.0" ],
		[ "a container image", "docker://alpine:3.20" ],
	] )( "refuses an action pinned to %s", ( _label, uses ) => {
		expect( check( { "bad.yml": workflow( { uses } ) }, {} ) ).toEqual( [ expect.stringContaining( "must be pinned" ) ] );
	} );

	test( "refuses an unpinned action written as a flow mapping", () => {
		const text = workflow().replace( /- uses: .*/, '- {uses: "actions/checkout@v6"}' );
		expect( check( { "bad.yml": text }, {} ) ).toEqual( [ expect.stringContaining( "must be pinned" ) ] );
	} );

	test( "refuses a pinned action without its version comment", () => {
		expect( check( { "bad.yml": workflow( { uses: `actions/checkout@${ SHA }` } ) }, {} ) ).toEqual( [ expect.stringContaining( "trailing comment" ) ] );
	} );

	test.each( [
		[ "no permissions", "" ],
		[ "write-all", "permissions: write-all\n" ],
		[ "contents: write", "permissions:\n  contents: write\n" ],
		[ "an extra scope", "permissions:\n  contents: read\n  packages: write\n" ],
	] )( "refuses a workflow with %s at the top", ( _label, permissions ) => {
		expect( check( { "bad.yml": workflow( { permissions } ) }, {} ) ).toEqual( [ expect.stringContaining( "top-level permissions" ) ] );
	} );

	test( "refuses an expression expanded inside run", () => {
		expect( check( { "bad.yml": workflow( { run: 'echo "${{ github.ref_name }}"' } ) }, {} ) ).toEqual( [ expect.stringContaining( "inside run" ) ] );
	} );

	test.each( [
		[ "no check", [ download, "@php bin/tool.phar" ] ],
		[ "a check that is not on the next line", [ download, "@php bin/tool.phar", verify() ] ],
		[ "a check for another file", [ download.replaceAll( "tool", "other" ), verify() ] ],
		[ "a check without the trailing --", [ download, verify( "" ) ] ],
		[ "--output and no check", [ "curl --output ./bin/tool.phar https://example.com/tool.phar" ] ],
		[ "combined short flags and no check", [ "curl -sSLo bin/tool.phar https://example.com/tool.phar" ] ],
		[ "wget and no check", [ "wget -O bin/tool.phar https://example.com/tool.phar" ] ],
	] )( "refuses a phar download with %s", ( _label, lines ) => {
		expect( check( {}, { tool: lines } ) ).toEqual( [ expect.stringContaining( "without a sha256 check" ) ] );
	} );
} );
