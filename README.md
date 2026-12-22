# PageSathi 4.5.31 with Lucide

This is the development source for the independent PageSathi distribution. It uses the public Elementor 4.4.1 distribution as a base. AppSathi maintains these modifications. No affiliation or endorsement is implied. This checkout contains no prebuilt PageSathi ZIP, paid extension or hosted service.

[Migration checks and rollback](MIGRATION.md) explain the preview workflow and known limits. Back up the site and compare layouts before switching a published page.

## Directory review changes

AppSathi, 2026-12-22. The local directory build adds document-specific first-use authorization, input validation, isolated image helpers and cache handling, and WordPress REST, revision and locale compatibility fixes. It updates the JavaScript output hashes. Use the manifest in this source archive for this candidate. The previously published tag alone produces a different build.

## Build from an empty output directory

Use a fresh checkout with Python 3.13 and Node 22.24.0 (npm 10.9.9). Put these two input archives beside this README, retaining their file names. Do not extract them. The build verifies the pinned digests first.

- [elementor.4.4.1.zip](https://downloads.wordpress.org/plugin/elementor.4.4.1.zip) from WordPress.org. SHA-256 dbc14b8d91b8ab5636d35421034e5a78698849c05b0489731611bd0033f13e5b.
- [motion-12.34.0.tgz](https://registry.npmjs.org/motion/-/motion-12.34.0.tgz) from npm. See motion-integrity.txt for the SHA-512 digest.

Run these commands from the checkout root.

    npm ci --ignore-scripts
    npm run build

Alternatively run `python assemble.py PATH_TO_ELEMENTOR_ZIP PATH_TO_MOTION_TGZ` after npm ci. No network access is needed during assembly. The output folder is pagesathi. The installable file is pagesathi-4.5.31.zip. A clean checkout is required for another build so that a previous output cannot conceal missing sources.

## What the build does

- Reads 639 local files in src, including PHP, JavaScript, CSS, markup, images and notices. No .min.js or .min.css files are stored there.
- Restores 2,059 files directly from the official upstream distribution using the source names and hashes in manifest.csv. Where indicated, the builder substitutes three product name spellings.
- Copies Motion's development file, production file and license from its original archive.
- Generates 26 modified widget styles from widget-overrides, compacts 117 JS and CSS pairs with syntax checks, and uses pinned Terser for the two custom tools.
- Checks every output SHA-256 against manifest.csv, then packages only the 2,847 files inside pagesathi. Compression libraries can affect the ZIP digest across machines. The file digests are the cross-platform check.

The manifest pins the 4.5.31 release. For development, edit the corresponding source file and review the resulting digest changes before updating the manifest. Use a clean output path. Do not deploy this repository directly to WordPress.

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

    python distribution/direct.py pagesathi-4.5.31.zip pagesathi-direct-4.5.31.zip

Use the direct ZIP as the public release asset. Sign its exact digest in the AppSathi release manifest. Only offer a previous build that has been reviewed for rollback. The plugin checks signatures using PHP Sodium and leaves automatic installation under WordPress administrator control.

For AppSathi Free versions before 4.5.29, upload the direct ZIP once via Plugins, Add Plugin, Upload Plugin, and replace the installed copy. Use Plugins, PageSathi updates for release notes and rollback. Take a full backup before reverting. Restoring plugin files leaves database changes in place and disables automatic installation for that plugin. A rollback to 4.5.28 requires another manual upload.
