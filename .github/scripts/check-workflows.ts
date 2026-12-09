// Fails when a workflow or a build download drops one of the supply chain rules:
// actions pinned to a commit, a read-only default token, no expression expanded into shell text,
// and a sha256 check on every phar the build downloads and runs.
// Usage: bun .github/scripts/check-workflows.ts (Bun 1.2.21 or newer, for Bun.YAML)
import { readdirSync, readFileSync } from "node:fs";

type Workflow = {
	permissions?: Record<string, string>;
	jobs?: Record<string, { uses?: string; steps?: { name?: string; uses?: string; run?: string }[] }>;
};
type Scripts = Record<string, string | string[]>;

/** Returns one message per broken rule. `workflows` maps a file name to its YAML text. */
export function check( workflows: Record<string, string>, scripts: Scripts ): string[] {
	const errors: string[] = [];

	for ( const [ name, text ] of Object.entries( workflows ) ) {
		// An empty file parses to null: it then fails the permissions rule instead of throwing.
		const workflow = ( Bun.YAML.parse( text ) ?? {} ) as Workflow;

		if ( JSON.stringify( workflow.permissions ) !== '{"contents":"read"}' ) {
			errors.push( `${ name }: top-level permissions must be exactly "contents: read"` );
		}

		// Every `uses` value of the parsed workflow, so no YAML spelling (a flow mapping, quotes) slips past.
		const used = Object.values( workflow.jobs ?? {} ).flatMap( ( job ) => [ job.uses, ...( job.steps ?? [] ).map( ( step ) => step.uses ) ] ).filter( ( uses ) => uses !== undefined ).map( String );

		// The version comment is not part of the parsed value, so it is read from the raw lines: a line
		// that starts with a `uses` key holding one of those values must end with it. Text that only
		// names a pinned action (a comment, a shell command that prints one) does not start that way.
		for ( const [ , uses, rest ] of text.matchAll( /^\s*(?:-\s+)?\{?\s*["']?uses["']?\s*:\s*["']?([\w.-]+\/[\w./-]+@[0-9a-f]{40})(.*)$/gm ) ) {
			if ( used.includes( uses ) && ! /\s# v?\d[\w.-]*\s*$/.test( rest ) ) {
				errors.push( `${ name }: "${ uses }" needs its version in a trailing comment (# v1.2.3)` );
			}
		}

		for ( const uses of used ) {
			if ( ! uses.startsWith( "./" ) && ! /^[\w.-]+\/[\w./-]+@[0-9a-f]{40}$/.test( uses ) ) {
				errors.push( `${ name }: "${ uses }" must be pinned to a full commit SHA` );
			}
		}

		for ( const [ id, job ] of Object.entries( workflow.jobs ?? {} ) ) {
			for ( const step of job.steps ?? [] ) {
				if ( typeof step.run === "string" && step.run.includes( "${{" ) ) {
					errors.push( `${ name }: job "${ id }", step "${ step.name ?? step.run.split( "\n" )[ 0 ] }" expands \${{ }} inside run; pass it through env` );
				}
			}
		}
	}

	for ( const [ script, lines ] of Object.entries( scripts ) ) {
		// wp-cli is a developer convenience that tracks the latest build; it is not part of any build.
		if ( script === "wp-cli" ) {
			continue;
		}
		[ lines ].flat().forEach( ( line, index, all ) => {
			// Any curl or wget that names a phar under bin/, whatever flags it uses.
			const phar = line.match( /\b(?:curl|wget)\b.*?(?:\.\/)?(bin\/[\w.-]+\.phar)/ )?.[ 1 ];
			if ( ! phar ) {
				return;
			}
			const verified = `if ( hash_file( 'sha256', '${ phar }' ) !== '`;
			const next = all[ index + 1 ] ?? "";
			const start = next.indexOf( verified );
			// Composer appends the caller's arguments to every script line, so the check must end in
			// " --" or an argument like --version would replace it.
			if ( start === -1 || ! /^[0-9a-f]{64}' \) \{ .*exit\( 1 \); \}" --$/.test( next.slice( start + verified.length ) ) ) {
				errors.push( `composer.json: script "${ script }" downloads ${ phar } without a sha256 check on the next line` );
			}
		} );
	}

	return errors;
}

if ( import.meta.main ) {
	const dir = ".github/workflows";
	const workflows = Object.fromEntries(
		readdirSync( dir ).filter( ( file ) => /\.ya?ml$/.test( file ) ).map( ( file ) => [ file, readFileSync( `${ dir }/${ file }`, "utf8" ) ] )
	);
	const errors = check( workflows, JSON.parse( readFileSync( "composer.json", "utf8" ) ).scripts );
	if ( errors.length ) {
		console.error( errors.join( "\n" ) );
		process.exit( 1 );
	}
	console.log( `${ Object.keys( workflows ).length } workflows and the build downloads follow the supply chain rules.` );
}
