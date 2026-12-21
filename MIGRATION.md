# Bulk migration in PageSathi 4.5.2

Open PageSathi → Migration Manager as an administrator with unfiltered HTML and page publishing permissions. Select up to 50 published pages per list. Check compatibility, then create draft previews. Compare each original and draft before choosing Import reviewed pages. Preview sizes are available via Compare sizes. Forms, site kits and Theme Builder rules need manual review. Do not publish drafts separately.

Each batch runs one page per WordPress cron event or authenticated progress request. Keep the tab open when cron is disabled. Jobs expire after 24 hours. Each page retains its last 20 operations. A failed page does not cancel the others. Already migrated pages may be selected only for restoration. Keep Elementor active and restore before editing. A modified page requires manual review. Back up the site before migrating.

For automated QA, use the disposable installation below and run test-bulk-migration.php from its WordPress root with PAGESATHI_QA=disposable and PHP 8.2. The suite creates test pages and drafts. Reset the disposable database afterwards.

# PageSathi 4.5.0

Use a staging copy. Keep Elementor active, open PageSathi as an administrator with unfiltered HTML and select a published page. Choose Check compatibility, then Create preview draft. Compare all three widths with the original before confirming. The switch keeps the original page ID, content and URL. The preview is a separate WordPress draft. Discard it manually after review and never publish it separately.

The report checks layout structure and registered widget types. A passing report cannot verify CSS selectors, fonts, global styles, dynamic content, forms or external integrations. Site kits, Pro templates and theme display rules are outside this import. Keep both builders installed during evaluation. Existing PageSathi sites without active Elementor retain legacy reads.

Use Restore Elementor design on the same screen before making further edits. The switch saves a page metadata snapshot and temporarily masks Elementor's edit flag. Rollback removes matching PageSathi data and restores the original renderer. Later edits can block rollback to avoid overwriting changes. Keep an independent site backup.

## Regression test

Run only in a disposable local WordPress at http://127.0.0.1:18550 with Elementor 4.4.1 and PageSathi 4.5.0 active, admin ID 1 and PAGESATHI_QA set to disposable. From the WordPress root run php /path/to/test-migration.php with each argument in order, one PHP process per step.

    seed
    preview
    apply
    rollback
    verify
    preview
    stale

The test writes sample pages, drafts and qa_* options, simulates admin-post requests and intentionally changes a sample setting for stale preview rejection. Discard the test database afterward. For a visual check capture the original page, draft preview, switched page and restored page at 390, 768 and 1440 CSS pixels. Capture while each state is active because switching invalidates generated CSS files.

## Stable storage in 4.5.0 and Pro 4.4.4

Pro writes new entries to the site-prefixed pagesathi_pro_submissions, pagesathi_pro_submissions_values and pagesathi_pro_submissions_actions_log tables. Existing submissions remain in their previous tables. No history is imported automatically. Take a database backup before switching and review any earlier submissions separately.

## Historical beta 3 compatibility checks

The beta 3 tests used PageSathi Pro 4.4.4-beta1 on staging. Only simple text, textarea and email fields using save-to-database alone are eligible. An email-only field was exercised end to end. Do not switch pages with delivery actions, advanced fields or integrations. Confirm the notification destination separately. Preview submissions and requests to the previous handler during a switch are blocked.

That beta used the pagesathi_submissions tables under the site prefix. Previous shared entries stay in e_submissions. There is no automatic history import. Back up and review old entries before deployment. Rollback switches the renderer and leaves all submission history in its original storage.

On MariaDB 10.4.32 the test saved records under the correct builder before switching, after switching and after rollback. Repeating the schema installer left all six table checksums unchanged. Native forms sent to local SMTP and HTTP receivers only. No external deliveries were tested. Three bundled themes passed the nested layout comparison at three widths. Oracle MySQL and production upgrades are unverified.

## Historical beta 2 compatibility checks

The importer copies hex palette entries to the individual page. It keeps Elementor's cache shortcode intact and requests separate PageSathi widget styles. Beta 2 excluded forms even when a matching widget was registered. A shared name does not guarantee compatible storage or email actions.

Local tests used WordPress 7.1.4, SQLite, Elementor and Elementor Pro 4.4.1, Essential Addons Lite 6.8.13 and a patched local PageSathi Pro 4.4.3. The unpatched Pro build collides on print_error and assumes an unavailable MCP base class. Do not combine those unpatched builds. Both Pro plugins use the e_submissions tables. Do not deploy on production until database ownership and upgrades are reviewed on MySQL.

A nested six-widget layout matched original, preview, switched and restored screenshots at 390, 768 and 1440 px. Essential Addons Info Box was blocked. Isolated AJAX tests rejected invalid email addresses and saved one valid test record per builder. No external delivery or webhook execution was tested.
