// Fails when a workflow or a build download drops one of the supply chain rules:
// actions pinned to a commit, a read-only default token, no expression expanded into shell text,
// and a sha256 check on every phar the build downloads and runs.
// Usage: bun .github/scripts/check-workflows.ts
import { readdirSync, readFileSync } from "node:fs";

const dir = ".github/workflows";
const errors: string[] = [];

for ( const name of readdirSync( dir ).filter( ( file ) => /\.ya?ml$/.test( file ) ) ) {
	const text = readFileSync( `${ dir }/${ name }`, "utf8" );
	const workflow = Bun.YAML.parse( text ) as {
		permissions?: Record<string, string>;
		jobs: Record<string, { uses?: string; steps?: { name?: string; uses?: string; run?: string }[] }>;
	};

	if ( JSON.stringify( workflow.permissions ) !== '{"contents":"read"}' ) {
		errors.push( `${ name }: top-level permissions must be exactly "contents: read"` );
	}

	// Checked on the raw lines, because the version comment is not part of the parsed value.
	for ( const [ , uses ] of text.matchAll( /^\s*(?:- )?uses:\s*(.+)$/gm ) ) {
		if ( ! uses.startsWith( "./" ) && ! /^[\w.-]+\/[\w./-]+@[0-9a-f]{40} # v?\d[\w.-]*$/.test( uses ) ) {
			errors.push( `${ name }: "${ uses }" must be pinned as owner/repo@<40-char sha> # <version>` );
		}
	}

	for ( const [ id, job ] of Object.entries( workflow.jobs ) ) {
		for ( const step of job.steps ?? [] ) {
			if ( step.run?.includes( "${{" ) ) {
				errors.push( `${ name }: job "${ id }", step "${ step.name ?? step.run.split( "\n" )[ 0 ] }" expands \${{ }} inside run; pass it through env` );
			}
		}
	}
}

// Composer appends the caller's arguments to every script line, so the check must end in " --"
// or an argument like --version would replace it.
const scripts: Record<string, string | string[]> = JSON.parse( readFileSync( "composer.json", "utf8" ) ).scripts;
for ( const [ script, lines ] of Object.entries( scripts ) ) {
	// wp-cli is a developer convenience that tracks the latest build; it is not part of any build.
	if ( script === "wp-cli" ) {
		continue;
	}
	[ lines ].flat().forEach( ( line, index, all ) => {
		const phar = line.match( /curl\b.*-o (bin\/[\w.-]+\.phar)/ )?.[ 1 ];
		const next = all[ index + 1 ] ?? "";
		if ( phar && ! ( new RegExp( `hash_file\\( 'sha256', '${ phar }' \\) === '[0-9a-f]{64}'` ).test( next ) && next.endsWith( " --" ) ) ) {
			errors.push( `composer.json: script "${ script }" downloads ${ phar } without a sha256 check on the next line` );
		}
	} );
}

if ( errors.length ) {
	console.error( errors.join( "\n" ) );
	process.exit( 1 );
}
console.log( "Workflows and build downloads follow the supply chain rules." );
