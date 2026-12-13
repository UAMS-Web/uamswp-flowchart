One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The Flowchart block cannot be saved yet](#the-flowchart-block-cannot-be-saved-yet)
- [A page shows the numbered list but no chart](#a-page-shows-the-numbered-list-but-no-chart)
- [The chart could not be drawn](#the-chart-could-not-be-drawn)
- [The chart is too large to save](#the-chart-is-too-large-to-save)
- [Check this block: in the editor's preview](#check-this-block-in-the-editors-preview)
- [Refusing to run: the Integration suite's own Composer setup is not installed](#refusing-to-run-the-integration-suites-own-composer-setup-is-not-installed)
- [Refusing to run: no WordPress at the path](#refusing-to-run-no-wordpress-at-the-path)
- [Refusing to run: WP_TESTS_DB_NAME is the database the install uses](#refusing-to-run-wp_tests_db_name-is-the-database-the-install-uses)
- [FAIL: files in the download are not what the plugin runs](#fail-files-in-the-download-are-not-what-the-plugin-runs)
- [A file the plugin needs is missing after a WP Pusher install](#a-file-the-plugin-needs-is-missing-after-a-wp-pusher-install)
- [The plugin requires PHP 8.2 or newer and has not loaded](#the-plugin-requires-php-82-or-newer-and-has-not-loaded)
- [No Version header in uamswp-flowchart.php](#no-version-header-in-uamswp-flowchartphp)
- [Fixed](#fixed)

## The Flowchart block cannot be saved yet

WordPress shows a notice such as `The Flowchart block 'Getting a referral' cannot be saved yet. Step 3 has no title. Add one.`, and the **Save draft**, **Publish** or **Update** button does nothing.

**Cause:** a step check failed. The block keeps the page from saving a flowchart a reader cannot follow: a missing title, a choice with no label or target, a step nothing leads to, or no path that ends.

**Fix:** the block lists every problem, each with a **Go to step** button. Fix each one; saving unlocks when the list is empty. [Writing good steps](Writing-good-steps.md) covers why each rule is there.

## A page shows the numbered list but no chart

The page shows the flowchart's title and numbered steps, and no chart above them.

**Cause:** one of these:

- The chart is saved by the editor, so a flowchart that has not been saved since the editor was installed (a page made by hand or by a script, or from an earlier version of the plugin) has none.
- The chart could not be drawn, or was too large to save, when the page was last saved.
- The block is narrower than 600 pixels, or the reader uses Windows high contrast (forced colors). The chart is hidden by design, and the list carries every step.

**Fix:** open the page in the block editor, wait for the **Chart** panel to say the chart is drawn, and save. A chart hidden by width or forced colors needs no fix.

## The chart could not be drawn

The **Chart** panel says `The chart could not be drawn.`

**Cause:** the editor could not load or run its chart library, which it loads the first time a Flowchart block is opened.

**Fix:** the page can still be saved; it shows the numbered list without a chart. Change a step to try again, or reload the editor. If it keeps happening on one site, check the browser console for a blocked script and [report it](https://github.com/UAMS-Web/uamswp-flowchart/issues).

## The chart is too large to save

The **Chart** panel says `The chart is too large to save.`

**Cause:** the drawn chart is over 204,800 bytes, the most the block stores in the page.

**Fix:** shorten some step titles, or split the process into two flowcharts. The page still saves, and shows the numbered list without a chart.

## Check this block: in the editor's preview

A box headed **Check this block:** appears above a flowchart in the block editor's preview.

**Cause:** the saved flowchart has a problem or a warning (a step cut to its length limit, a step past the 20-step limit not shown, or an entry that is not a step). The box is shown only in the editor's preview, to people who can edit posts; the published page never shows it.

**Fix:** open the page in the block editor, fix what the box lists, and save.

## Refusing to run: the Integration suite's own Composer setup is not installed

`composer test:integration` stops with:

```text
Refusing to run: the Integration suite's own Composer setup is not installed.
Run `composer setup:integration` (or `composer install` in tests/Integration) first.
```

**Cause:** the integration suite has its own `composer.json` in `tests/Integration/` (PHPUnit 9.6, `wp-phpunit`, the polyfills), separate from the root's Pest setup, and its `vendor/` is missing.

**Fix:** run `composer setup:integration`.

## Refusing to run: no WordPress at the path

`composer test:integration` stops with `Refusing to run: no WordPress at <path>.`

**Cause:** the suite boots a real WordPress. Unset, `WP_TESTS_ABSPATH` points at the install this checkout sits in, five levels up from `tests/Integration/`, and there is none there.

**Fix:** check the plugin out inside a WordPress install (`wp-content/plugins/<slug>`), or point `WP_TESTS_ABSPATH` at a core copy, for example one fetched with `wp core download --path=<dir>`.

## Refusing to run: WP_TESTS_DB_NAME is the database the install uses

`composer test:integration` stops with:

```text
Refusing to run: WP_TESTS_DB_NAME is '<name>', the database the
WordPress install at <path> uses. The test installer drops every table it
finds. Point WP_TESTS_DB_NAME at a database you can afford to lose.
```

**Cause:** the test installer drops every table it finds and rebuilds the schema. The bootstrap reads `DB_NAME` from the surrounding install's `wp-config.php` and refuses when the test database is the same one.

**Fix:** set `WP_TESTS_DB_NAME` to a database nothing else uses, and create it first (the default is `uamswp_flowchart_tests`).

## FAIL: files in the download are not what the plugin runs

`composer check:archive`, or the download-archive check in CI, ends with:

```text
FAIL: <n> of <m> file(s) in the download are not what the plugin runs; add a keep-list to .gitattributes (see the keep-the-download-to-what-runs rule)
```

Each offending path is listed above it as `not for the download: <path>`.

**Cause:** a keep-list line puts back a path that is configuration, documentation, tests or build tooling, or the first two deny lines of `.gitattributes` were removed.

**Fix:** remove the offending `-export-ignore` line, or restore `/* export-ignore` and `/.* export-ignore` at the top of the keep-list. [Adding a runtime folder](Adding-a-runtime-folder.md) shows the shape.

## A file the plugin needs is missing after a WP Pusher install

The plugin works in development and fails on a site, and the site's copy of the plugin has no folder the code loads from.

**Cause:** the folder is not in the keep-list, so `git archive` leaves it out of the branch download and the release ZIP. The download-archive check reports files that should not ship; it does not report a runtime file that is missing.

**Fix:** add the folder's two `-export-ignore` lines, as [Adding a runtime folder](Adding-a-runtime-folder.md) describes.

## The plugin requires PHP 8.2 or newer and has not loaded

An administrator sees the notice `UAMSWP Flowchart requires PHP 8.2 or newer and has not loaded.`, and none of the plugin's screens appear.

**Cause:** the site runs a PHP older than the floor. `Requires PHP` in the header stops an install on an older PHP, but not a site that is downgraded underneath an active plugin; the floor guard in the main file shows this notice instead of a fatal error.

**Fix:** move the site to PHP 8.2 or newer.

## No Version header in uamswp-flowchart.php

`composer build` stops with `Error: No Version header in uamswp-flowchart.php`.

**Cause:** `scripts/build-zip.mjs` names the ZIP from the main file's `Version` header when no `--version` is passed, and the header has no `Version:` line.

**Fix:** restore the `Version:` line in the plugin header. [Cutting a release](Cutting-a-release.md) covers where the number is written.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.
