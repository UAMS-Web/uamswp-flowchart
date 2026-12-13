# Build status

The running record the spec's handoff brief asks for: the phase, what passed, what is next and what is blocked. Newest phase last.

## Where things stand

- **Issue:** #9, on the branch `9-wiki`.
- **Phase:** 4, the wiki and v0.1.0. See *Phase 4*.
- **Waiting on a person:** the manual accessibility checks, #17; the department-editor session, #15; the v0.1.0 release, which the project owner cuts.
- **Phase 3** merged in #16.
- **Phase 2** passed and merged in #14.
- **Phase 1** (hard gate) passed and merged in #13. Every gate case passes. Case 1 was revised on Dec. 12, 2026, after its entity codes proved not to decode in Mermaid 12.4.1 (see *Mermaid labels* and `docs/DECISIONS.md`); the project owner accepted the revised case over the HTML and CSS fallback.

## Claim register checks

The spec's Assumed and Inferred claims (section 9), checked before the code that depends on them.

| Claim | Result | How it was checked |
| --- | --- | --- |
| Mermaid labels accept numeric entity codes such as `#35;` | **False** with `htmlLabels: false` | Rendered in Chrome with Mermaid 12.4.1: `#35;`, `#34;` and `#quot;` show as `&#35;`, `&#34;` and `&quot;`. Only `&amp;`, `&lt;`, `&gt;`, `#amp;` and `#lt;` decode. See *Mermaid labels*. |
| A browser runs no script and loads no external resource from an SVG used as an `<img>` | Confirmed in Chrome | `tests/chart/check.mjs` serves a page whose data-URI image carries a `script`, a CSS `@import`, an external `image` and an `onload`: the server receives no request from it. The same SVG opened as a document makes 4 requests (the control). |
| The `post` allowed-tags list has no SVG elements | Confirmed by effect | `tests/Integration/ChartStorageTest.php`: an SVG stored unencoded loses its markup on a save by a user without `unfiltered_html`, on a single site and a multisite. |
| An image keeps its own colors in forced colors mode | Not measured directly; the chart is hidden instead | `tests/a11y/check.mjs` emulates forced colors in Chrome (`emulateMedia`, with a `matchMedia` control that must read true) and requires the chart to be hidden, which the `forced-colors` rule in `style.css` does. With that rule removed the check fails. Whether the image would otherwise keep its colors was not measured, because the block never shows it there. |

## Tooling in this environment

- PHP 8.3.6. The lock needs PHP 8.4 (Pest 5), so the Unit suite ran from a scratch copy of the tree with Pest 4.7.8 copied from Filtered List's tree, outside `composer.json`. CI runs the locked versions.
- PHPStan 2.3.7 and Rector 2.9.2 (the lock has 2.4.0 and 2.9.4) ran from a separate tool install with `szepeviktor/phpstan-wordpress`, against the same scratch copy, with the repository's own settings. Pint 1.32.3 and PHPCS ran from the Pest 4 copy.
- The Integration suite ran on its own locked PHPUnit 9.6, against WordPress `7.2.1-alpha-65971` and MariaDB, single site and multisite. CI runs WordPress 7.0.8.
- Chrome for Testing 158 on Linux, where `Arial` resolves to Liberation Sans. Not yet measured on macOS or Windows.

## Phase 0: scaffold and public

Passed in #4 (the template's names) and #5 (repository settings, public, the shared sync).

## Phase 1: the chart pipeline (hard gate)

| Case | Result | Where |
| --- | --- | --- |
| 1: definitions, and hostile labels | Pass, as revised on Dec. 12, 2026 (see *Mermaid labels*) | `tests/js/chart-source.test.js` (each fixture's definition, by hand for five and by a separate implementation for the rest); `tests/chart/check.mjs` (Mermaid parses every fixture and every printable ASCII character in a title, and each title shows as typed) |
| 2: fingerprints | Pass: PHP and JavaScript both equal values from a third, separate implementation for all 11 fixtures, and all 11 differ | `tests/Unit/FingerprintTest.php`, `tests/js/chart-source.test.js` |
| 3: the SVG in Chromium | Pass: 14 charts, no `foreignObject`, `script` or `on*` attribute, every title and choice label in the text | `tests/chart/check.mjs` |
| 4: storage survives a save without `unfiltered_html` | Pass, single site (an Author) and multisite (a site Editor) | `tests/Integration/ChartStorageTest.php` |
| 5: `ChartImage` refuses a bad value | Pass: not base64, over 200 KB, not XML, a root other than `svg`, a document type. The renderer's half ("then shows no chart") lands with the renderer in #7 | `tests/Unit/ChartImageTest.php` |
| 6: a stale chart is not shown | Pass at `ChartImage::forBlock`: the stale fixture's chart passes on its own and is refused beside its steps. The rendered page's half lands in #7 | `tests/Unit/ChartImageTest.php` |

The Phase 1 checks beyond the numbered cases, in `tests/chart/check.mjs`:

- **Clipping:** in every chart, each node's text lies inside its shape (inside the polygon for a diamond), and each edge label's text inside its background.
- **The page's image:** each chart loads as a data-URI `<img>` at its own size.
- **Size:** the largest fixture chart is 110,261 bytes. A synthetic chart of 20 steps, each with an 80-character title and four 4-choice decisions, measured 144,273 bytes (192,364 base64), under the 204,800-byte cap. Most of the size is path data written to a dozen or more decimal places; rounding it to two cut that chart by 25 percent, which the editor can do in #8 if charts near the cap.
- **Without `unsafe-eval`:** Mermaid rendered the referral fixture on a page whose policy allows scripts from its own origin and inline, and not `unsafe-eval`, with no console error.

### Mermaid labels

Section 4 says to write every label character outside letters, digits and spaces as an entity code. Mermaid 12.4.1 does not decode entity codes in SVG labels, so every such character would show as `&#35;` and the like. Instead a label is written as typed, inside double quotes, and only what Mermaid would read as something other than text is changed (the rules are in the header of `blocks/flowchart/mermaid-source.js`):

- a straight double quote becomes a curly one;
- a `#` or `&` that starts an entity gets a word joiner (U+2060) after it;
- `%%` gets a word joiner between the signs;
- `<` and `>` become the single angle quotation marks U+2039 and U+203A;
- a label that starts with a backtick gets a word joiner before it;
- control characters become spaces.

`<` and `>` were first written as `&lt;` and `&gt;`, which Mermaid decodes, but it splits a word too long for its box one character at a time, and an entity split across two lines shows as typed: `&lt;/script>` in the hostile fixture. The chart is decorative and the text version keeps the real characters.

What this proves: Mermaid parses every fixture and every printable ASCII character alone, inside a word and doubled; each title and choice label shows exactly as the rules say; and no chart holds a `foreignObject` or a script. With the encoding broken on purpose (angle brackets left bare), the check fails on the hostile fixture and on a printable ASCII chart.

What it did not meet: case 1's original list. Labels in the hostile fixture still hold `[`, `]`, `{`, `}` and backticks, unchanged, because Mermaid reads them as text inside quotes and changing them would change what the chart shows. The project owner accepted the revised case on Dec. 12, 2026; `docs/SPEC.md` section 4 and case 1 now say what is checked.

### CSP on UAMS sites

Read Dec. 12, 2026 with `curl -I`: uamshealth.com, medicine.uams.edu and nursing.uams.edu send `Content-Security-Policy: block-all-mixed-content;` and a `Content-Security-Policy-Report-Only` whose `img-src` includes `data:`, so data-URI charts load and would still load if that policy were enforced. www.uams.edu sends no policy.

### Decisions taken in this phase

- **The fingerprint is taken from the stored `steps` attribute as it is,** not from the sanitized model, so the editor and PHP compute it from the same input. Values that are not strings read as empty, and a steps or choices value that is not a list reads as none. The separators are the four ASCII information separators. Section 4 places it after the model; this placement means a chart drawn by the editor stays valid whatever the sanitizer later drops.
- **Choice labels are edge labels written `s1 -- "label" --> s2`,** which keeps a `|` in a label from being read as syntax.
- **The SVG fixture `tests/Fixtures/referral.svg`** is a chart Mermaid 12.4.1 drew for the referral fixture, used by the storage test and available to the renderer's tests.

## Phase 2: the step model, the checks and the text version

On the branch `7-step-model` (#7). Measured on that branch's tree, with the tooling above.

| Case | Result | Where |
| --- | --- | --- |
| 5 and 6, the rendered page's half | Pass: a chart that is not base64, not XML, another root, over 200 KB, or stale beside its steps shows no `figure` and no `img`, and the list is unchanged | `tests/Unit/RendererTest.php`, `tests/Integration/RenderTest.php` |
| 7: hostile text | Pass: every title, detail and label prints as text, and the block's markup holds only the expected elements and attributes | `tests/Unit/RendererTest.php` |
| 8: the checks | Pass: each problem in `invalid.json` and `only-loop.json` once, naming its step, and none for the valid fixtures; `limits.json` keeps 20 steps and 4 choices with a warning per drop | `tests/Unit/CheckerTest.php`, `tests/Unit/SanitizerTest.php` |
| 9: the rendered referral | Pass: a `<section>` labeled by its heading, an `<ol>`, choice links whose `href` matches an `li` id in the same block, and "Then go to step 2" on the step that rejoins | `tests/Unit/RendererTest.php`, `tests/Integration/RenderTest.php` |
| 10 and 11: axe, reflow and forced colors | Pass: 12 fixtures on 3 backgrounds at 1280 and 320 px, 72 pages checked, no violation and no horizontal scroll; the planted low-contrast page reported 6 of 6; the chart shown at 1280 px, hidden at 320 px and under forced colors. The same with the UAMS 2020 theme's `app.css` loaded | `tests/a11y/render.php`, `tests/a11y/check.mjs` (`npm run test:a11y`, in the CI `chart` job) |

The a11y check's control: with the container query and the `forced-colors` rule removed from `style.css`, it fails on all six chart cases.

Counts on this branch: Unit 209 tests (370 assertions); Integration 13 tests on a single site (63 assertions) and on a multisite (65); JS 43; mutation 100 percent on `Sanitizer`, `Checker`, `Renderer`, `Module`, `Plugin`, `Model\Step` and `Model\Problem` with no untested or uncovered mutant.

### Decisions taken in this phase

- **Text is not tag-stripped.** The sanitizer trims, drops control characters and cuts to length; the template escapes every value at output. A title such as `<b>Yes</b>` shows as typed rather than losing characters.
- **Any sanitizer warning hides the chart,** since a dropped step or choice means the stored chart no longer shows what the list shows.
- **A `next` target that names no step is a problem** (`NEXT_NO_TARGET`), in addition to the five the spec lists, so a target left over from a removed step is reported.
- **A choice with no label reads "Go to step N",** and a choice with no target reads "No step is chosen yet." These appear only while the checks block saving or after a save that bypassed them.
- **A block with no steps prints nothing on the page,** and in the editor preview shows its problems.
- **`templates/` is in the PHPCS file list,** so an unescaped echo there fails `phpcs`.
- **A problem carries its step, title and choice as typed fields,** not a list of message arguments.

### Not yet measured

- Text clipping inside chart shapes with the fonts on macOS and Windows; measured on Linux only.
- The manual checks the spec sets before release: NVDA or JAWS, VoiceOver, 200 and 400 percent zoom, and forced colors on a real display.

## Phase 3: the editor, the templates and the help

On the branch `8-editor` (#8). Measured on that branch's tree, with the tooling above, against a disposable WordPress `7.2.1-alpha-65971` site (SQLite) served by PHP's built-in server, in Chrome for Testing 158 on Linux.

| Case | Result | Where |
| --- | --- | --- |
| 12: the save lock | Pass: `invalid.json` locks saving with a notice naming the block, the first problem and how many more; the four problems listed in the block are word for word the four the server's preview lists; fixing them one at a time keeps the lock until the last fix, which unlocks it. With Mermaid's file blocked, the editor says the chart could not be drawn, saving stays unlocked, and the post saves with its steps and no chart | `tests/a11y/editor.mjs` (`npm run a11y:editor`), passes 2 and 3 |
| 13: the keyboard-only pass | Pass: see *The keyboard pass* | `tests/a11y/editor.mjs`, pass 1 |

The checks in the editor are `blocks/flowchart/checks.js`, a JavaScript copy of `Sanitizer` and `Checker`. `tests/Fixtures/checks/expected.json`, written from the PHP classes, holds what PHP finds for every fixture and for 14 edge cases (an empty block, duplicate ids, a step that leads to itself, Unicode spaces, entries that are not objects, over-long text, five choices and more). `tests/js/checks.test.js` and `tests/Unit/ChecksParityTest.php` hold each side to it. With one problem code in `checks.js` changed on purpose, 6 of the 31 JavaScript tests fail.

### The keyboard pass

Run on Dec. 12, 2026, twice in a row, 42 checks each, no failure. With no mouse event, in 134 key presses, it:

1. signs in, opens a new page, types the title and inserts the **Referral path** template with the slash command `/referral path`; the template draws its chart and does not lock saving;
2. adds a step (focus goes to its title), types its title, and moves it up (focus follows it to its new place, and the button is named "Move step 4, 'Bring your insurance card', up"); the step is then unreachable, saving locks and the notice names it;
3. points the "Yes" choice of step 2 at it from the "Goes to" menu with the arrow keys, which unlocks saving;
4. adds a choice (focus goes to its label) and removes it (focus goes to the previous choice's label);
5. removes step 3, which the "No" choice leads to: the editor asks first, the question takes focus, "Keep it" returns focus to the remove button, and "Remove the step" removes it, clears the choice's target and sends focus to the previous step's title; saving locks until the choice is pointed at step 1;
6. saves with Ctrl+S; the saved steps are the edited ones and the saved chart's fingerprint matches them.

Two defects the pass found were fixed on this branch:

- **The arrow keys left a menu.** The block editor moves focus to the next field when an arrow key is pressed in a block, so a keyboard user could not change a "Goes to" or "After this step" choice by its arrow keys. The form now keeps arrow, Home, End, Page Up and Page Down keys in a menu.
- **The block crashed when its problem list grew.** WordPress's `Notice` speaks its content by rendering it to a string, and the "Go to step" buttons in the list use hooks, which broke that render once the list changed length. The list now gives `Notice` its sentences as text to speak.

### The department-editor session

Not held on this branch: it needs a department editor and the project owner, so it moved to [#15](https://github.com/UAMS-Web/uamswp-flowchart/issues/15), which records the findings here when it is held.

### Decisions taken in this phase

- **The editor's checks are a copy of the PHP checks,** held to them by a shared record, because the save lock must run in the editor and the page must apply the same rules.
- **Removing a step clears the choices that led to it, and leaves a "next step" that led to it pointing at the removed id.** An empty "next step" means "the step below", so clearing it would send the reader on without a word; the left-over id is reported as `NEXT_NO_TARGET` and its menu reads "A step that was removed: choose another".
- **The chart is redrawn 0.4 seconds after the steps stop changing,** only while the checks pass and the sanitizer drops nothing, and not when the fingerprint already matches. Storing it does not add an undo step. A chart over 204,800 bytes is not stored, and the editor says so; path rounding was not needed for any fixture.
- **Mermaid loads the first time a Flowchart block mounts in the editor,** from the plugin's copy, and a failed load is retried on the next change.
- **Step ids are made in the editor** (`fc` and eight random characters) and repaired when a block's steps were pasted without them or with duplicates.
- **The editor gets its choices, limits and Mermaid's address from PHP** (`window.uamswpFlowchartEditor`), so the limits are written once.

### Not yet measured

- The keyboard pass with a screen reader running, and on macOS and Windows.
- The editor at 200 and 400 percent zoom.

## Phase 4: the wiki and v0.1.0

The wiki pages the spec lists are in `docs/wiki/`: [Using the block](wiki/Using-the-block.md), [Writing good steps](wiki/Writing-good-steps.md), [Accessibility](wiki/Accessibility.md) and [Cutting a release](wiki/Cutting-a-release.md), which replaced the template's page of that name. Troubleshooting gained an entry for each message the editor and the preview show, and for a page with no chart. Home, the sidebar and the footer list the new pages, and the footer reads `Written against v0.1.0.`

`node .claude/skills/github-wiki/scripts/check-wiki-current.mjs --release v0.1.0` reports one finding, that no release carries v0.1.0 yet, which the tag clears. Every link between pages resolves to a file in the folder.

`readme.txt` describes the block and its 0.1.0 changelog entry, and the README's status names what the release waits on.

### The manual checks

Not run on this branch. The definition of done asks for a real process from one department on a UAMS 2020 theme test page, at Wide and Content widths on all three backgrounds, with NVDA or VoiceOver and at 400% zoom. They need a person at a screen reader and a test site on that theme, so they moved to [#17](https://github.com/UAMS-Web/uamswp-flowchart/issues/17). Its results go here and in the Accessibility page's table, which lists each check as not yet run.

### The release notes

Drafted for the project owner on the #9 pull request, from `gen_release_notes.py` over the history to date. The owner regenerates them at the tag, so they include this branch, and cuts the release as [Cutting a release](wiki/Cutting-a-release.md) describes.
