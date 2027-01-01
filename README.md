# PageSathi 4.5.43 with Lucide

This is the development source for the independent PageSathi distribution. It uses the public Elementor 4.4.1 distribution as a base. AppSathi maintains these modifications. No affiliation or endorsement is implied. This checkout contains no prebuilt PageSathi ZIP, paid extension or hosted service.

[Migration checks and rollback](MIGRATION.md) explain the preview workflow and known limits. Back up the site and compare layouts before switching a published page.

## Canvas asset loading in 4.5.42

Simple Canvas documents use a smaller frontend stylesheet. Forms keep the column rules needed for responsive fields. Static documents can omit shared frontend scripts when no interactive widget or dependent script requires them. Editor previews, unknown widgets and older section layouts keep the normal assets.

Return false from the WordPress filter `pagesathi/layout_assets/enabled` to opt a page out, or from `pagesathi/layout_assets/static_scripts` to keep the frontend scripts. Both filters receive the page ID as their second argument. Third-party scripts that need the frontend runtime should declare `pagesathi-frontend` as a dependency.

## Cloud Library

The optional editor action opens the AppSathi catalog after consent. Remote layouts are converted to native widgets using a restricted set of fields. No remote HTML or scripts are imported. Kit pages are saved as drafts. The AppSathi catalog and license service runs separately on the provider site.

## Local review 27

AppSathi, 2026-12-26. Keep shared document slugs registered once with Elementor. Maintain PageSathi editor support and taxonomy associations. Omit builder documents from the user-selectable post types. Saved content and settings are not rewritten.

Run test-cpt-coexistence.php only on disposable WordPress at 127.0.0.1:18550 with PAGESATHI_QA=disposable and QA70_DB set to the disposable SQLite filename or the local pschecked70 MySQL fixture. Test PageSathi alone and with Elementor. The fixture expects the default component and global style modules.

## Local review 26

AppSathi, 2026-12-26. Validate export IDs and attachments, bind SQL values, preserve comment metadata values and reset the export list on reuse. Check kit confirmation against the current user, action and post. Require manage_options for usage recalculation. Read-only routes use the shared parser. Run test-export-confirmation.php only on disposable WordPress at 127.0.0.1:18550 with PAGESATHI_QA=disposable and QA70_DB set to the disposable SQLite filename or a dedicated local pschecked70 MySQL fixture. It creates posts, comments and an attachment.

## Local review 25

AppSathi, 2026-12-26. Escape admin overview and experiment text, attributes, links, form tokens and the canvas title at output. Use a numeric Safe Mode editor ID.

## Local review 24

AppSathi, 2026-12-26. Input checks for onboarding, element manager, JavaScript logs, image requests, feedback, Connect, preview and template uploads. Local images no longer require a remote URL. Clarified OpenAI data handling. Only run test-admin-input.php on disposable WordPress at 127.0.0.1:18550 with PAGESATHI_QA=disposable and QA70_DB pointing to a disposable SQLite database or dedicated local MySQL pschecked70. The test modifies the fixture.

## Local review 22

AppSathi, 2026-12-26. Escape Connect widget text and URLs. Validate popup event IDs against signed admin actions. Encode popup data as JavaScript literals. test-connect-output.php is only for disposable WordPress fixtures at 127.0.0.1:18550 with PAGESATHI_QA=disposable and QA68_DB set to the disposable SQLite database filename, or local MySQL pschecked68.

## Local review 21

AppSathi, 2026-12-26. Validate the kit AJAX request before dispatch. Handle remote provider errors before logging. Run test-kit-dispatch.php only in a disposable local fixture at 127.0.0.1:18550 with PAGESATHI_QA=disposable.

## Local review 20

AppSathi, 2026-12-26. Guard concurrent queue lease and transient writes on the SQLite drop-in using an empty sidecar file beside the database. The lock is advisory. The option row remains authoritative. The test-sqlite-guard.php script requires a disposable SQLite copy .ht.qa60.sqlite with PAGESATHI_QA=disposable and QA60_SQLITE=yes on 127.0.0.1:18550.

## Local review 19

AppSathi, 2026-12-26. Site-specific background workers stay bound to the blog where they were constructed. Create a worker for the active blog after switching sites. The test-network-scope.php fixture uses a disposable two-site MySQL network at qa44.test, database prefix psnetwork44, with PAGESATHI_QA=disposable. Never run against a production network.

## Local review 18

AppSathi, 2026-12-26. Dispatch deprecated hooks with the native WordPress API. WordPress now reports their use through deprecated_hook_run and can emit WP_DEBUG notices. To run test-native-deprecation.php use the disposable WordPress fixture with PAGESATHI_QA=disposable and QA59_NATIVE=yes on 127.0.0.1:18550. Run again with QA59_DEBUG=yes to check the three expected notices.

## Local review 17

AppSathi, 2026-12-26. Validate render parameters before nonce verification. Run test-render-mode.php in the disposable WordPress fixture with PAGESATHI_QA=disposable on 127.0.0.1:18550.

## Local review 16

AppSathi, 2026-12-23. URL replacement now only rewrites documents in its original cache invalidation list. Newly matching pages outside the snapshot can be updated by the next run. Run test-url-snapshot.php only in the disposable local fixture.

## Local review 15

AppSathi, 2026-12-23. Worker ownership reads still use the database. A failed read prevents work, and a successful read reconciles stale cached option values. Failed legacy option deletions stop cleanup and repair the cached miss. Use test-worker-cache-recovery.php on a disposable local site.

## Local review 14

AppSathi, 2026-12-23. Queue reading now distinguishes failed scans from empty queues. After a failed write, yield instead of immediately replaying a job. Payload reads repair negative WordPress option cache entries for verified rows only. Jobs must remain idempotent as a later retry can repeat a callback. Run test-queue-failures.php only on the disposable local fixture.

## Local review 13

AppSathi, 2026-12-23. After an atomic worker lease insert, remove its cached miss from WordPress notoptions and invalidate its cached value. Lease ownership still uses fresh database reads. Use test-lease-cache.php only on the disposable fixture.

## Local review 12

AppSathi, 2026-12-23. The async TLS filter now receives the actual transport URL. Text filters receive a per-render WP_Widget_Text context as a third argument. The WordPress widget form action passes the widget and form result by reference. Run test-hook-signatures.php in the disposable local test fixture only.

## Local review 11

AppSathi, 2026-12-23. Failed version reads now raise a migration error instead of returning an empty result. A worker clears its pending count and cursor after an exception and keeps the pending job for retry. Run test-upgrade-retry.php only on a disposable fixture.

## Local review 10

AppSathi, 2026-12-23. Status probes and cleanup use the same queue reader as consumption, with a literal prefix check for wildcard-sensitive adapters. Editor and Connect share strict request choices. Run test-queue-routing.php on an isolated WordPress fixture only.

## Local review 9

AppSathi, 2026-12-22. Override-all now checks the entire class set before starting a transaction. Invalid JSON, ID mismatches, duplicate labels, missing files and incomplete sets block the replacement. On a failed preflight only errors are returned. Run test-replacement.php in the isolated WordPress fixture only.

## Local review 8

AppSathi, 2026-12-22. Upgrade counts no longer depend on the previous database statement. Post generation changes invalidate the page and count cache. The URL tool matches the encoded source before updating. Re-enable any active Safe Mode session to install the paired helper. The new helper accepts only expiring server records. Run test-upgrade-cache.php on a disposable site only.

## Local review 7

AppSathi, 2026-12-22. The migration dashboard uses ID-only WordPress queries, checks edit access before history lookup and keeps display rows in a non-persistent group. Upgrade lookups use the posts cache generation. Class reconciliation compares distinct versions instead of a ten-row sample. Safe Mode validates positive decimal preview IDs. Run test-migration-dashboard.php only on the specified disposable fixture.

## Local review 6

AppSathi, 2026-12-22. Browser callbacks require the original signed URL. REST and CLI keep the pending code private. Per-site generation markers invalidate PageSathi migration caches, independently of Elementor. Historical option cleanup reads up to 200 rows at once. New runs define PAGESATHI_IS_UPGRADING. Document reads still recognize IS_PAGESATHI_UPGRADE. Migrate custom consumers to the new flag. Run test-cache-connect.php on a disposable WordPress fixture only.

## Local review 5

AppSathi, 2026-12-22. Global class migration uses WordPress metadata queries. Queue filters run once per identifier, legacy first. The atomic widget debug branch emits the pagesathi/atomic/diagnostic action with level and allowlisted event instead of writing a file directly. Opt-in database logging is unchanged. Test test-class-queues.php only in the disposable fixture.

## Local review 4

AppSathi, 2026-12-22. Scope WXR attachment remapping to new records and same-session mappings, protect orphan relationships, disable shared event storage and erasure, and limit historical title repairs to revisions. Run test-import-privacy.php only on the isolated fixture.

## Local review 3

AppSathi, 2026-12-22. The internal Background_Task::query_col now accepts named operations, not arbitrary SQL. Two legacy Pro request shapes are recognized for widget and popup upgrades. Other custom SQL callers must migrate before using this candidate. Twig deprecation calls, including compiled templates, now reference the bundled Symfony namespace directly. Clear any persistent compiled Twig template caches on upgrade. Keep the existing dependency notices.

Use test-review.php and test-upgrade-queries.php only on a disposable WordPress fixture as described in the scripts. They create and remove data.

## Directory review changes

AppSathi, 2026-12-22. The local directory build adds document-specific first-use authorization, input validation, isolated image helpers and cache handling, and WordPress REST, revision and locale compatibility fixes. It updates the JavaScript output hashes. Use the manifest in this source archive for this candidate. The previously published tag alone produces a different build.

## Build from an empty output directory

Use a fresh checkout with Python 3.13 and Node 22.24.0 (npm 10.9.9). Put these two input archives beside this README, retaining their file names. Do not extract them. The build verifies the pinned digests first.

- [elementor.4.4.1.zip](https://downloads.wordpress.org/plugin/elementor.4.4.1.zip) from WordPress.org. SHA-256 dbc14b8d91b8ab5636d35421034e5a78698849c05b0489731611bd0033f13e5b.
- [motion-12.34.0.tgz](https://registry.npmjs.org/motion/-/motion-12.34.0.tgz) from npm. See motion-integrity.txt for the SHA-512 digest.

Run these commands from the checkout root.

    npm ci --ignore-scripts
    npm run build

Alternatively run `python assemble.py PATH_TO_ELEMENTOR_ZIP PATH_TO_MOTION_TGZ` after npm ci. No network access is needed during assembly. The output folder is pagesathi. The installable file is pagesathi-4.5.42.zip. A clean checkout is required for another build so that a previous output cannot conceal missing sources.

## What the build does

- Reads 679 local files in src, including PHP, JavaScript, CSS, markup, images and notices. No .min.js or .min.css files are stored there.
- Restores 2,027 files directly from the official upstream distribution using the source names and hashes in manifest.csv. Where indicated, the builder substitutes three product name spellings.
- Copies Motion's development file, production file and license from its original archive.
- Rebuilds the two Canvas stylesheets from the frontend-canvas files in widget-overrides.
- Generates 26 modified widget styles from widget-overrides, compacts 117 JS and CSS pairs with syntax checks, and uses pinned Terser for the two custom tools.
- Checks every output SHA-256 against manifest.csv, then packages only the 2,857 files inside pagesathi. Compression libraries can affect the ZIP digest across machines. The file digests are the cross-platform check.

The manifest pins the 4.5.42 release. For development, edit the corresponding source file and review the resulting digest changes before updating the manifest. Use a clean output path. Do not deploy this repository directly to WordPress.

## R19 changes

AppSathi, 2026-12-20. Use verified HTTPS by default for loopback jobs. Leave REST error handling with WordPress, limit development notices to debug mode, and invalidate cached posts, metadata and legacy options during URL remapping and upgrades.

## R18 changes

AppSathi, 2026-12-20. Restore editor state after widget rendering. Handle missing autosaves, invalid library tabs and database transaction failures. Invalidate metadata caches while keeping active upstream Markdown data separate. Reuse server version details within each request.

## R17 changes

AppSathi, 2026-12-20. Scope additional PHP variables to the plugin prefix. Preserve WordPress registry and REST globals. Use explicit prepared queries for legacy and current transient cleanup. Normalize submitted AI settings before comparison.

## R16 changes

AppSathi, 2026-12-20. Validate editor and preview identifiers, guard non-string query parameters and verify the notice nonce before processing. Replace the compact theme contact handler with a readable adapter. The adapter submits the existing contact fields to the same theme-configured WordPress handler. It leaves entered text intact on failure. Prefix local PHP variables in the editor and admin templates. For the JavaScript file map see javascript-sources.csv. An assembled input refers to the matching release row in the same table. The SHA-256 column covers each output file.

## Test

PHP 8.2 was used for development tests. Run these commands after the build.

    npm run verify
    npm test
    php test-modes.php browser
    php test-modes.php xhr
    php test-modes.php rest
    php test-modes.php cli
    npm --prefix qa-react ci --ignore-scripts
    npm --prefix qa-react test
    node qa-react/contact.cjs

The React tests exercise the shell and inspector in jsdom with mocked editor services. Test again in WordPress with the target browser and React version. The offline tests make no account or payment requests.

## Provenance and licenses

The [upstream development tree](https://github.com/elementor/elementor/tree/f1bfaf709b520f8306393b49e38c262843012e81) contains the original editor development modules, tool configuration and lockfiles. This build applies PageSathi's changes at the readable distribution level. The upstream references in upstream-modules.csv do not establish the existence or contents of a separate modified TypeScript project. This build does not compile the original upstream development tree.

See LICENSE, src/pagesathi/third-party-notices.txt, third-party/review and the notices retained within individual packages. Review outstanding licensing and provenance questions before publication.

## Source reference verification

The 3,334 rows in source-references.csv resolve the embedded source references listed in upstream-modules.csv. Of these, 3,331 paths were cross-checked using the pinned upstream Git tree and local Git object IDs. The remaining three identify individual files in two TanStack npm releases. Their SHA-256 values cover the unpacked files and the integrity fields cover the archives. These references locate upstream sources. They do not claim byte equality with a development project predating the PageSathi modifications. For the exact build inputs use javascript-sources.csv and manifest.csv.

## Editor icon sources

The 517 historical class names and Unicode slots in icons.csv are compatibility identifiers. They map to 282 Lucide designs. These include generic controls for brand-specific actions. The font family identifier eicons remains available to existing CSS. No original Eicons font, CSS or SVG data is used for those outputs. The plugin ships its own local WOFF2 and inline paths, with the ISC and MIT notices in assets/lib/lucide/LICENSE.txt.

To regenerate the checked-in icon assets before assembly, download [lucide-static 1.94.0](https://registry.npmjs.org/lucide-static/-/lucide-static-1.94.0.tgz). The generator checks the SHA-256 before reading the archive. From the repository root, run the following in a Python 3.13 environment.

    python -m pip install skia-pathops==0.9.2 fonttools==4.66.1 brotli==1.2.0
    python icons.py lucide-static-1.94.0.tgz
    git diff --exit-code -- src/pagesathi/assets/lib/lucide

The generator expands round strokes to paths. The stylesheet in the minified location is generated by removing line breaks during assembly. The asset cache version 6.0.0 is independent of the upstream Lucide version.

## Updates for direct downloads

The default package targets the WordPress directory and keeps its update channel. For downloads from AppSathi run the following after building the default ZIP.

    python distribution/direct.py pagesathi-4.5.42.zip pagesathi-direct-4.5.42.zip

Use the direct ZIP as the public release asset. Sign its exact digest in the AppSathi release manifest. Only offer a previous build that has been reviewed for rollback. The plugin checks signatures using PHP Sodium and leaves automatic installation under WordPress administrator control.

For AppSathi Free versions before 4.5.29, upload the direct ZIP once via Plugins, Add Plugin, Upload Plugin, and replace the installed copy. Use Plugins, PageSathi updates for release notes and rollback. Take a full backup before reverting. Restoring plugin files leaves database changes in place and disables automatic installation for that plugin. A rollback to 4.5.28 requires another manual upload.

## Performance settings

Open PageSathi > Settings > Performance. Automatic mode selects CSS and scripts for supported Canvas layouts. Simple layouts can use smaller Google Fonts requests and inline small local widget styles. Compatibility mode restores full Canvas assets. Check the existing Optimized Markup status before changing selectors on older sites.

For supported JPEG and PNG files, choose Optimize for PageSathi in the Media Library list view. The original stays available. WebP generation requires server support. Layout decisions use the WordPress object cache. Reuse across requests depends on a persistent cache.

## Custom code editing in 4.5.43

Choose Code and then Page layout to select Default, Full Width or Canvas. Canvas is selected once when you enter custom code on an empty page draft with the default template. Save with the document toolbar. A code autosave does not publish a design.

Click an element to edit its supported fields. Use Actions or right-click to move, copy or duplicate it. HTML and native widgets share compatible controls. Complex HTML stays in the source document. Inserted native widgets retain their own settings. Script-generated children may require editing the source or JavaScript directly.

For the Chrome regression tests, install playwright-core in your test environment and run the qa-react/code-*.cjs files from src/pagesathi. Set WP_CM to a WordPress wp-includes/js/codemirror/ directory with a trailing slash. PS_WIDGETS can point to a JSON array of registered widget keys for the optional drag routing test. This exercises placement and event handling with a simulated editor. It does not verify each third-party widget's saved output.
