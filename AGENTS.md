# FakerPress — Agent & Developer Guide

## Prerequisites

| Tool | Version | Notes |
|------|---------|-------|
| PHP | 8.1+ | MAMP, Homebrew, or system PHP |
| Composer | 2.x | [getcomposer.org](https://getcomposer.org) |
| Node | 18+ | Required by Bun / @wordpress/scripts |
| Bun | 1.x | [bun.sh](https://bun.sh) |
| WordPress | 6.4+ | Local install (MAMP, Local, Valet, etc.) |

## Quick Start

```bash
# 1. Install PHP dependencies + build vendor/prefixed packages (Strauss)
composer install

# 2. Install Node dependencies
bun install

# 3. Build JS and CSS assets
bun run build
```

After these three steps the plugin is ready to activate in WordPress.

## Build Commands

### PHP (Composer)

| Command | What it does |
|---------|-------------|
| `composer install` | Install deps + run Strauss (auto via post-install hook) |
| `composer strauss` | Run Strauss on freshly installed packages (namespace-prefix third-party packages into `vendor/prefixed/`). Once it has run it stops with "Nothing to prefix": use `composer install` to prefix again |
| `composer dump-autoload` | Regenerate autoloader without reinstalling |

Strauss vendor-prefixes all third-party packages under `FakerPress\ThirdParty\` into `vendor/prefixed/`. This runs automatically on `composer install` and `composer update`. Right after Strauss, `dev/strauss-fixup.php` puts back one Faker job title that Strauss rewrites by mistake; its header says when it can be removed.

### JS / CSS (bun + @wordpress/scripts)

| Command | What it does |
|---------|-------------|
| `bun run build` | Production build — compiles JS and PostCSS into `build/` and `src/resources/css/` |
| `bun run start` | Watch mode with source maps for development |
| `bun run lint` | Lint JS and CSS |
| `bun run format:js` | Auto-fix JS lint issues |
| `bun run format:css` | Auto-fix CSS lint issues |

**Source files:**
- CSS: `src/resources/pcss/*.pcss` — PostCSS compiled to `src/resources/css/`
- Packages: `src/resources/packages/` — modern module entry points compiled to `build/packages/`

**Build tool:** `@wordpress/scripts` with custom webpack config (`webpack.config.js`) using `@stellarwp/tyson` helpers.

### Changelog

WordPress.org truncates a readme Changelog section over 5,000 words, so `readme.txt` keeps only the newest whole versions (up to 4,000 words) and `CHANGELOG.md` keeps every version.

- Write changelog entries in `readme.txt` only. Its text for a version replaces that version in `CHANGELOG.md`.
- `bun run dev/changelog.ts` moves new versions into `CHANGELOG.md` and cuts `readme.txt` back under the budget; `--check` exits 1 when either file would change. The readme workflow runs it on `main` after a merge that changes `readme.txt`, before it regenerates `readme.md` and `src/data/readme.php`, so a release PR doesn't need to.
- `CHANGELOG.md` is not shipped in the zip; the readme links to it on GitHub.

### Live Preview (WordPress.org)

`assets/blueprints/blueprint.json` is the [WordPress Playground blueprint](https://developer.wordpress.org/plugins/wordpress-org/previews-and-blueprints/) behind the Live Preview button on the plugin page. It installs FakerPress from the directory, logs in and opens the Posts generator. Like the rest of `assets/`, it is not shipped in the zip.

- **Keep the `installPlugin` step.** WordPress.org only looks for the plugin in `steps`: with the top-level `plugins` shorthand it adds a second install.
- **WordPress.org always previews on the latest WordPress**, whatever `preferredVersions.wp` says, and caps the file at 100 KB.
- **Test a change** by opening the pushed file in Playground: `https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/bordoni/fakerpress/<branch>/assets/blueprints/blueprint.json`. Generate posts, open one, then erase.

No workflow publishes `assets/`: the release workflows only write `tags/` and `trunk/readme.txt`. A committer publishes the blueprint by hand, from a checkout of `main`:

```bash
# First time: creates assets/blueprints/ in SVN.
svn import assets/blueprints https://plugins.svn.wordpress.org/fakerpress/assets/blueprints \
  -m "Add the Live Preview blueprint" --username <wordpress.org username>

# Later changes, in a fresh folder each time.
SVN_DIR="$(mktemp -d)" &&
  svn checkout https://plugins.svn.wordpress.org/fakerpress/assets/blueprints "$SVN_DIR" &&
  cp assets/blueprints/blueprint.json "$SVN_DIR/" &&
  svn commit "$SVN_DIR/blueprint.json" -m "Update the Live Preview blueprint" --username <wordpress.org username>
```

Once WordPress.org has imported the commit, committers see a **Test Preview** button on the [plugin page](https://wordpress.org/plugins/fakerpress/). To show **Live Preview** to everyone, go to the page's [Advanced view](https://wordpress.org/plugins/fakerpress/advanced/), find **Toggle Live Preview** and press **Please toggle the Live Preview link for FakerPress**. The same button turns it off.

## Development Workflow

**After any JS or CSS change, recompile before considering the work done.** WordPress only enqueues the compiled output in `build/` and `src/resources/css/` — the source files under `src/resources/` are never loaded directly, so an un-recompiled edit will not appear in the browser or in tests.

- Run `bun run build` after each batch of JS/CSS edits to refresh the compiled bundles.
- If a `bun run start` watcher is already running in the background, edits are picked up automatically and a manual `bun run build` is not required — but if there is any doubt about whether the watcher is active, run `bun run build` to be safe.

## Gitignored Build Artifacts

These directories are generated and must NOT be committed:

- `vendor/` — Composer dependencies (includes `vendor/prefixed/` — Strauss-prefixed packages)
- `build/` — Compiled JS/CSS bundles
- `src/resources/css/` — Compiled CSS output
- `node_modules/` — Node dependencies
- `bin/` — Downloaded tool binaries (strauss.phar, etc.)

## Project Structure

```
fakerpress.php                  # Plugin entry point, defines __FP_FILE__
src/
├── FakerPress/
│   ├── Plugin.php              # Boot, container bindings, autoload
│   ├── Module/                 # Data generation modules (Post, User, Term, Comment, Attachment)
│   │   ├── Abstract_Module.php # set() → generate() → save() chain
│   │   └── Factory.php         # Module registry
│   ├── Provider/               # Faker providers (WP_Post, WP_User, HTML, Image/*)
│   ├── REST/                   # REST API (v1) — endpoints, controller, OpenAPI docs
│   │   ├── Controller.php      # Service provider, registers routes on rest_api_init
│   │   ├── Abstract_Endpoint.php
│   │   └── Endpoints/          # Posts, Users, Terms, Comments, Attachments, Documentation
│   ├── Admin/                  # Admin pages and views
│   ├── Ajax.php                # AJAX search handlers for the admin pickers (generate moved to REST)
│   ├── Assets.php              # Script/style registration
│   └── Field.php               # Legacy form field renderer (deprecated, do not extend)
├── functions/                  # Helper functions (container.php, load.php, etc.)
├── resources/
│   ├── pcss/                   # Source PostCSS files
│   └── img/                    # Static images (SVG icon)
└── templates/                  # PHP view templates
```

## Architecture Notes

- **Container:** DI52 (vendor/prefixed). Use helpers: `singleton()`, `make()`, `bind()`, `register()`
- **Module lifecycle:** `$module->set(params)->generate()->save()` — `parse_request()` orchestrates this
- **REST namespace:** `fakerpress/v1` — endpoints at `/fakerpress/v1/{module}/generate`
- **Service Providers:** extend `FakerPress\Contracts\Service_Provider`, registered via `Plugin::register()`
- **Version:** `Plugin::VERSION` in `src/FakerPress/Plugin.php`

## Testing

### Test Commands

| Command | What it does |
|---------|-------------|
| `composer test:wpunit` | Run WPUnit integration tests via Codeception |
| `vendor/bin/codecept run wpunit` | Run WPUnit tests directly |
| `composer lint:php` | Run PHPCS code standards checks |
| `composer lint:php:fix` | Auto-fix PHPCS violations with PHPCBF |
| `composer analyse:php` | Run PHPStan (level 5, WordPress stubs) against `phpstan-baseline.neon` |
| `composer analyse:php:baseline` | Regenerate `phpstan-baseline.neon` |

### Test Directory Structure

```
tests/
├── _bootstrap.php              # Global test bootstrap
├── _data/                      # Test fixtures and data
├── _output/                    # Test output (gitignored)
├── _support/
│   ├── WpunitTester.php        # Actor class
│   ├── _generated/             # Auto-generated actor methods (gitignored)
│   └── Helper/
│       └── Wpunit.php          # Custom helper module
├── wpunit.suite.dist.yml       # Suite config (WPLoader + Asserts)
└── wpunit/
    ├── _bootstrap.php          # Suite bootstrap (WPLoader handles WP)
    └── PluginTest.php          # Plugin smoke tests
```

### Running Tests Locally

1. Create a `.env.testing` file (gitignored) with your local WordPress paths:
   ```
   WP_ROOT_FOLDER=/path/to/wordpress
   WP_URL=http://fakerpress.test
   WP_DOMAIN=fakerpress.test
   WP_DB_URL=mysql://root:root@127.0.0.1:3306/fakerpress_test
   WP_TABLE_PREFIX=wp_
   ```
2. Run `composer test:wpunit`

### Running Tests with SLIC

SLIC containers use `codeception.slic.yml` and `.env.testing.slic` automatically.

## Tailwind CSS in WordPress Admin

Tailwind is used in `src/resources/packages/admin/` and compiled into `build/admin.css`. Two rules must always hold:

### Never use `@import "tailwindcss"` — use partial imports

`@import "tailwindcss" prefix(fp)` silently injects Tailwind's global preflight reset (`*`, `html`, `h1–h6`, `a`, `img`, `button`, etc.) into the page. The `prefix(fp)` modifier only renames utility classes — it does **not** scope resets. In the WordPress admin this breaks heading sizes, link underlines, form elements, and global layout.

Always use the two partial imports instead:

```css
@import "tailwindcss/theme" prefix(fp);
@import "tailwindcss/utilities" prefix(fp);
```

Then add a minimal scoped reset targeting only `#fakerpress-react-root *` in `@layer base` (already present in `globals.css`).

### Never try to strip `:not(#\#)` shims with a PostCSS plugin

Tailwind v4 injects `:not(#\#)` cascade-compatibility shims via `@tailwindcss/node`'s LightningCSS optimizer inside the `@tailwindcss/postcss` `Once` hook. These shims land in `result.root` **after** PostCSS `OnceExit` fires, making them invisible to any PostCSS plugin you add after `@tailwindcss/postcss`.

The correct fix is the `StripTailwindLayerHacksPlugin` webpack plugin in `webpack.config.js`, which strips them from compiled `.css` assets at `PROCESS_ASSETS_STAGE_DERIVED` (before `RtlCssPlugin`).

### Always use `fp:` (colon) prefix notation — never `fp-` (dash)

Tailwind v4 `prefix(fp)` generates CSS selectors with a **colon** separator: `.fp\:flex`, `.fp\:text-2xl`.
The dash form (`fp-flex`, `fp-text-2xl`) matches no generated rule and the style silently does nothing.

| Wrong | Correct |
|-------|---------|
| `fp-flex` | `fp:flex` |
| `fp-text-2xl` | `fp:text-2xl` |
| `hover:fp-bg-accent` | `fp:hover:bg-accent` |
| `sm:fp-w-auto` | `fp:sm:w-auto` |
| `last:fp-border-b-0` | `fp:last:border-b-0` |

**Rule:** The `fp:` prefix always comes **first**, before any variant modifier (`hover:`, `sm:`, `last:`, etc.).

## Coding Standards

- **PHP:** WordPress Coding Standards. Short array syntax (`[]`). Early returns to reduce nesting.
- **JavaScript:** ES6 and TypeScript with `@wordpress/scripts` linting, under `src/resources/packages/`.
- **CSS:** PostCSS with `postcss-nested` (not native CSS nesting). `&` means "this element".
- **Docblocks:** `@since <current_version_in_dev>` for new code (check `Plugin::VERSION`). Aligned params. Period-terminated descriptions.
- **Namespacing:** PSR-4 autoloading under `FakerPress\`. Third-party code under `FakerPress\ThirdParty\`.
- **Security:** Nonce verification on all requests. Capability checks via `get_permission_required()`. Sanitize all input.

### PHPCS — Validating PHP Code

**Before writing or modifying PHP code**, internalize these rules so you write compliant code on the first pass — do NOT write code and then fix lint errors in a second pass.

Key rules enforced by `phpcs.xml` (WordPress + StellarWP + VIP-Go):
- **Tabs for indentation**, never spaces. All PHP files use tabs.
- **Yoda conditions disabled** — write `$var === true`, not `true === $var`.
- **Spaces inside parentheses** — `if ( $condition )`, not `if ($condition)`.
- **Spaces after commas** — `func( $a, $b )`, not `func($a,$b)`.
- **Opening brace on same line** — `function foo() {`, `if ( $x ) {`.
- **`snake_case`** for functions and variables, `UPPER_SNAKE` for constants.
- **Short array syntax** — `[]` not `array()` (`Generic.Arrays.DisallowLongArraySyntax`).
- **No `else`** — prefer early returns over `else` blocks.
- **Strict comparisons** — `===` / `!==`, never `==` / `!=`.
- **Escaping output** — `esc_html()`, `esc_attr()`, `wp_kses()`, etc. on all echoed values.
- **Nonce verification** — `wp_verify_nonce()` / `check_ajax_referer()` on all form/AJAX handlers.
- **Direct DB queries** — use `$wpdb->prepare()`, never interpolate. Excluded in `src/Test.php`.
- **No `extract()`**, no `eval()`, no `compact()` in new code.

Run `composer lint:php -- <file>` to check a single file. Run `composer lint:php:fix -- <file>` to auto-fix.

When making changes to PHP files, run `composer lint:php -- <changed-files>` against only the files you touched before considering the task done. Do NOT run PHPCS against the entire codebase.

PHPCS only scans the directories listed as `<file>` in `phpcs.xml` (`fakerpress.php`, `src/FakerPress/`, `src/functions/`, `src/templates/`). A new top-level PHP directory of plugin code has to be added there. Build scripts under `dev/` and the tests stay out: they run outside WordPress, where the APIs the standard asks for do not exist.

### PHPStan — Static Analysis

`composer analyse:php` runs PHPStan at level 5 with `szepeviktor/phpstan-wordpress` (config: `phpstan.neon.dist`). CI runs it on every pull request. It needs `vendor/prefixed/`, so run `composer install` (or `composer strauss`) first.

- **The baseline only shrinks.** `phpstan-baseline.neon` lists the errors that existed when PHPStan was added. New code must not add to it: fix the error instead.
- **When you fix a baselined error**, PHPStan reports the now-unmatched baseline entry. Run `composer analyse:php:baseline` and commit the smaller baseline with the fix.
- **Never regenerate the baseline to hide a new error.** Use an inline `@phpstan-ignore <identifier>` with a reason only when PHPStan is provably wrong.
- The deprecated `Field.php`, `Fields/` and `src/templates/fields/` are excluded from analysis; they are scheduled for removal.

### Rules for New and Touched PHP Code

These apply to code you add or change. Existing code is not rewritten just to follow them, but a method you touch should move toward them.

- **PHP 8.1 compatible.** Enums, `readonly` properties, `never`, first-class callables and `new` in initializers are fine. Not allowed: `readonly` classes, typed class constants, standalone `true`/`null`/`false` types, DNF types, `#[\Override]`, or anything else from PHP 8.2+.
- **Constructor injection.** A class receives its collaborators as constructor parameters and the container (`make()`, `singleton()`) builds it. Do not call `make()` or `new` on a service from inside a method, and do not add new static state.
- **Typed value objects.** Data that crosses a boundary (request parameters, generation settings, results) travels as a small class with typed properties, not as a loose array whose keys every caller has to know. Validate once, when the object is built.
- **No option reads deep inside services.** `get_option()` and `get_user_meta()` belong at the edge (the REST endpoint, the admin view, the service provider), and the value is passed in. A service that needs a setting gets it through its constructor or as a parameter, so it can be tested without touching the database.
- **Typed exceptions, mapped to `WP_Error` only at REST.** Services throw a specific exception class (under `FakerPress\Exceptions\`) and never build a `WP_Error`. The REST endpoint catches it and turns it into a `WP_Error` with the right status code. Never let a raw `\Exception` reach the user.
- **Typed signatures.** Parameter and return types on every new method, nullable types written out (`?int`), and keep docblock types in line with the native ones so PHPStan can trust both.
- **REST endpoints declare a full `args` schema** (type, enum, minimum/maximum, `sanitize_callback`/`validate_callback` where the type alone is not enough) and read only the validated request values.
- **Escape on output, sanitize on input** — as in the PHPCS rules above.
- **Tests for every behavior change** in `tests/wpunit/`, next to the code's area (`Module/`, `REST/`, `Admin/`, `Provider/`).
