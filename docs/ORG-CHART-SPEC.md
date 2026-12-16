# UAMSWP Org Chart: build spec

The second block in this plugin, `uamswp/org-chart`, decided in [#20](https://github.com/UAMS-Web/uamswp-flowchart/issues/20) and specified here for [#22](https://github.com/UAMS-Web/uamswp-flowchart/issues/22). Read `docs/SPEC.md` first: this block reuses the Flowchart block's chart pipeline, and this spec states only what differs or what the sharing needs.

## 1. Answer first

An org chart block for UAMS department and unit pages. An editor enters people or roles, each with a title, a name, an optional second line and the one entry it reports to. The page shows a nested bulleted list of the structure (the text version, which carries everything) and, at wide enough block widths, a chart drawn from the same entries: boxes laid out **left to right**, each holding the title, the name and the second line on separate rows. The chart is drawn by Mermaid when the post is saved, stored as a base64 SVG, and shown as a decorative `<img alt="">`, exactly as the Flowchart block does.

**Recommended v1:** at most 30 entries, one top entry, no circular reporting, left-to-right layout always, the Flowchart block's colors and widths, and a warning in the editor when the chart is wider than the block. The chart pipeline is shared with `uamswp/flowchart` by moving the shared pieces into `blocks/shared/` and `includes/` before the new block is built; the Flowchart block's tests stay green through that move.

## 2. Users and jobs

- **Department and unit web editors** (often not web specialists) who need to show who leads a unit and who reports to whom, today done with images, tables or the knowledge base's "Organizing your Org Charts" guidance.
- **Visitors**, including screen reader and keyboard users, who need to find a person or a role and see where it sits.
- **Web Services**, who need org charts that stay accessible after the editor leaves, without a designer redrawing an image every time someone changes jobs.

## 3. Scope

### v1

- One block, `uamswp/org-chart`, in this plugin, with its own `block.json`, editor script, template and styles.
- Entries: title (required), name (empty means vacant), a second line, and "reports to". At most 30.
- Save checks: exactly one top entry; every "reports to" names an entry in the block; no entry reports to itself or through a loop to itself; every entry has a title.
- Text version: the title heading, an optional intro, and a nested `<ul>` built from the reporting lines.
- Chart: Mermaid `flowchart LR`, drawn at save, stored base64 with a fingerprint, shown as `<img alt="">` in an `aria-hidden` figure, hidden below a 600 px block width and under forced colors.
- Editor: add, remove and reorder entries; a "Reports to" menu per entry; the save checks; a warning when the drawn chart is wider than the block; starter templates.
- The shared-code extraction in section 4 and Phase 0.

### v1.1

- Top-to-bottom layout as an option for a shallow chart, if editors ask for it (rejected for v1 in `docs/DECISIONS.md`, 2026-12-16).
- A photo per entry in the text version.

### v2

- Pulling entries from a people directory instead of typing them.

### Out of scope

- Dotted-line (second) reporting relationships: each entry reports to at most one.
- More than one top entry in a block (two units are two blocks).
- Links from an entry to a profile page (an editor can put a link in the intro; per-entry links wait for a decision on how they read in the list).
- Collapsing or expanding branches, and any front-end JavaScript.
- Meaningful alt text on the chart, as the knowledge base article asks for: decided against in #20; the article is aligned in #23.

## 4. Architecture

```
uamswp-flowchart/
  blocks/
    shared/                  # new: plain scripts both editor scripts depend on
      chart-source.js        #   MERMAID_CONFIG, encodeLabel (moved from flowchart/mermaid-source.js)
      chart-render.js        #   loadMermaid(), render(definition) (moved from flowchart/index.js)
      fingerprint-core.js    #   the SHA-256 join with the U+001C..U+001F separators
    flowchart/               # unchanged behavior; now imports from shared
    org-chart/
      block.json
      index.js               # editor
      index.asset.php        # written by hand, as the Flowchart block's is
      org-source.js          # entries -> Mermaid `flowchart LR` definition
      org-fingerprint.js
      checks.js
      style.css
      editor.css
  includes/
    ChartImage.php           # takes the expected fingerprint from the caller (the seam below)
    Fingerprint.php          # Flowchart steps; its join moves to FingerprintCore
    FingerprintCore.php      # new: the shared join and hash
    OrgChart/
      Sanitizer.php
      Checker.php
      Renderer.php
      Fingerprint.php
  templates/
    org-chart.php
```

**Attributes** (`blocks/org-chart/block.json`):

| Attribute | Type | Default |
| --- | --- | --- |
| `title` | string | `""` |
| `headingLevel` | integer | `2` |
| `intro` | string | `""` |
| `entries` | array of `{id, title, name, note, reportsTo}` | `[]` |
| `chart` | string: the SVG, base64-encoded | `""` |
| `chartFingerprint` | string: SHA-256 hex of the entries the chart was drawn from | `""` |
| `backgroundColor` | string | `"bg-auto"` |
| `contentWidth` | string | `"wide"` |

**Field limits:** title 80 characters, name 60, note 60; at most 30 entries. `reportsTo` is another entry's `id`, or `""` for the top entry. `id`s are generated (`e1`, `e2` and so on, never reused within a block) and never typed.

### The shared pipeline, and the seam it needs

The Flowchart block's pipeline is reused as it is; three pieces move so both blocks can call them:

1. **`encodeLabel` and `MERMAID_CONFIG`** move from `blocks/flowchart/mermaid-source.js` to `blocks/shared/chart-source.js`, registered as their own script handle. `mermaid-source.js` keeps its exports by re-exporting them, so `tests/chart/check.mjs` and `tests/js/checks.test.js` need no change.
2. **Loading and rendering Mermaid** (the lazy load on first mount, the render call, the clearing of the chart when Mermaid fails) moves from `blocks/flowchart/index.js` to `blocks/shared/chart-render.js`. Each block's editor script depends on the handle.
3. **`ChartImage::forBlock()` hardcodes `Fingerprint::of($attributes['steps'])`.** It becomes `ChartImage::forBlock(array $attributes, string $expectedFingerprint)`: each renderer passes the fingerprint of its own data, and the decode, size cap (`MAX_BYTES = 204_800`), XML and root checks stay in one place. The fingerprint's join and hash move to `FingerprintCore` (PHP) and `fingerprint-core.js`, which both blocks' fingerprints call.

The Flowchart block's fixtures, expected fingerprints and chart check must produce byte-identical results before and after the move: Phase 0's gate.

### The org chart's definition

`org-source.js` turns the entries into a definition. Node ids are `n1`, `n2` and so on by position. Each box's label is the title, the name (or "Vacant" when the name is empty) and the note when there is one, each passed through `encodeLabel` and joined with `<br>`, which Mermaid 12.4.1 draws as separate `tspan` rows with `htmlLabels: false` and no `foreignObject` (measured for #22). Edges run from the entry reported to, to the entry reporting. The styles are the Flowchart block's: node fill `#FAF8F9`, border Cardinal `#9D2235` at 2 px, text `#212121`, connectors `#5D5B5C` at 2 px.

```
flowchart LR
  n1["Dean<br>Jordan Ellis, M.D."]
  n2["Chief Financial Officer<br>Marcus Webb"]
  n1 --> n2
  classDef default fill:#FAF8F9,stroke:#9D2235,stroke-width:2px,color:#212121
  linkStyle default stroke:#5D5B5C,stroke-width:2px
```

**Fingerprint:** the SHA-256 of each entry's id, title, name, note and `reportsTo`, joined with the shared separators. The intro and heading are left out, because the chart does not show them; every entry field is in, because the chart shows all of them.

### The layout: left to right, always

Decided 2026-12-16 (`docs/DECISIONS.md`). Measured in Chrome with the committed Mermaid build, the Flowchart block's configuration and every field at its limit (`npm run measure:org`, fixtures in `tests/Fixtures/org-chart/`):

| Shape, entries | Bytes | Drawn width | Scale at Wide (1,020 px) | Scale at Content (630 px) |
| --- | ---: | ---: | ---: | ---: |
| One manager, 30 reports (`wide`) | 160,960 | 620 | 1.00 | 1.00 |
| Four deputies, 30 entries (`bushy`) | 161,034 | 612 | 1.00 | 1.00 |
| A chain 30 deep (`deep`) | 153,866 | 5,736 | 0.18 | 0.11 |
| Typical, 12 entries (`typical`) | 36,750 | 592 | 1.00 | 1.00 |

Width in a left-to-right chart grows with the number of levels, not with the number of reports: 360 px for two levels, 552 for three, 744 for four, 936 for five and 1,128 for six. So a chart of up to five levels shows at full size on the Wide width, up to three on the Content width, and an org chart is rarely deeper. The trade is height: 30 reports to one manager draws about 9,700 px tall, which the list beside the chart carries.

**Size:** about 5.3 KB per entry whichever way it is drawn. At 30 entries the largest measured chart is 161,034 bytes, 79% of the 204,800-byte cap; at 40 entries `wide` and `bushy` are over it. Text written to defeat the line-breaking (many one-letter words) can push a chart past the cap below 30 entries; then the existing behavior applies: the chart is not stored, the editor says why, and the list is published.

### The text version

```html
<section class="wp-block-uamswp-org-chart uamswp-oc bg-auto uamswp-oc--wide" aria-labelledby="oc-ab12-h">
  <div class="uamswp-oc__inner">
    <h2 id="oc-ab12-h" class="uamswp-oc__title">College leadership</h2>
    <p class="uamswp-oc__intro">...</p>
    <figure class="uamswp-oc__chart" aria-hidden="true">
      <img src="data:image/svg+xml;base64,..." alt="" width="592" height="1101">
    </figure>
    <ul class="uamswp-oc__tree">
      <li><span class="uamswp-oc__role">Dean</span>: <span class="uamswp-oc__name">Jordan Ellis, M.D.</span>
        <ul>
          <li><span class="uamswp-oc__role">Chief Financial Officer</span>: <span class="uamswp-oc__name">Marcus Webb</span>
            <ul>
              <li><span class="uamswp-oc__role">Director of Finance</span>: <span class="uamswp-oc__name">Vacant</span>
                <span class="uamswp-oc__note">Position open</span></li>
            </ul></li>
        </ul></li>
    </ul>
  </div>
</section>
```

- Each item reads "Title: Name". A vacant entry reads "Title: Vacant". The note follows on its own line.
- An entry's reports are a nested `<ul>` inside its `<li>`, in the order they appear in the editor.
- The ids are unique per block instance on the page.

**No REST routes, no options, no database tables, no external APIs.** Uninstall removes nothing.

## 5. Accessibility contract

The block must meet WCAG 2.1 AA on White, Gray and Auto, under the UAMS 2020 theme and a default block theme. Where a row matches `docs/SPEC.md` section 5, the Flowchart block's check is reused unchanged.

| Criterion | Requirement |
| --- | --- |
| 1.1.1 Non-text content | The chart is `<img alt="">` inside an `aria-hidden` figure. The list beside it carries every title, name, note and reporting line, so the image is decorative (decided in #20). |
| 1.3.1 Info and relationships | The block is a `<section>` labeled by its title heading. Reporting lines are nested `<ul>` elements, so a screen reader announces the level and the number of items at each level. Entries are not headings. |
| 1.3.2 Meaningful sequence | DOM order is top entry first, then each report and its own reports in editor order. The chart, hidden from assistive technology, comes before the list. |
| 2.4.6 Headings and labels | The title level is the editor's choice from 2 to 5. |
| 1.4.1 Use of color | Nothing is told by color; position and the connectors carry the structure in the chart. |
| 1.4.3 Contrast (text) | List text is #212121 (16.1:1 on white); chart labels are #212121 on #FAF8F9 node fills. |
| 1.4.10 Reflow | Below a block width of 600 CSS px the chart is hidden and the list remains. At 320 CSS px nothing scrolls horizontally, at the deepest nesting the fixtures allow. |
| 1.4.11 Non-text contrast | Node borders Cardinal #9D2235 (7.3:1 on #FAF8F9), connectors #5D5B5C (6.7:1 on white), each 2 px. |
| 1.4.12 Text spacing | The list does not clip or overlap with the WCAG text-spacing override. |
| Forced colors | The chart is hidden under `@media (forced-colors: active)`; the list remains. |
| Editor: 2.1.1, 2.4.3, 3.3.1, 3.3.2, 4.1.2 | Core `@wordpress/components` controls with visible labels. Add, remove and move are buttons whose names include the entry ("Move entry 3, 'Chief Financial Officer', up"). The "Reports to" menu lists entries by title and name. The save notice names the entry and what to fix. After a remove, focus goes to the previous entry's title field, or the add button. |
| Motion | None. |
| Without JavaScript | The front end needs none. |

**Check:** the repository's axe-core run with the WCAG 2.0, 2.1 and 2.2 A and AA rules on every org chart fixture, on all three backgrounds, at full width and 320 px, plus a planted low-contrast fixture that must be reported. Manual checks before release: NVDA or JAWS, VoiceOver, 200% and 400% zoom, forced colors.

## 6. Build order

Tests are written before the code in each phase.

**Phase 0: share the pipeline (hard gate).** Move the three pieces in section 4 into `blocks/shared/`, `ChartImage` and `FingerprintCore`. Nothing new is built. The phase passes when, on the same commit base, `composer test`, `npm run test:js`, `npm run test:chart` and the integration suite report the same test counts as before the move, every Flowchart fixture's fingerprint and generated definition is byte-identical, and the keep-list check passes. **If any differs, stop** and record what moved in `docs/STATUS.md`.

**Phase 1: the org chart pipeline (hard gate).** `org-source.js`, the org fingerprint in JS and PHP, and the renderer's use of `ChartImage::forBlock()` with the org fingerprint. Prove with the fixtures in section 7:

- every fixture draws in Chrome with the shared configuration, with no `foreignObject`, `script` or `on*` attribute, and every title in the chart's text;
- at 30 entries every fixture is under 204,800 bytes, and the left-to-right widths match the table in section 4 to within 5%;
- a post saved by a site Editor on a multisite keeps the `chart` attribute byte for byte (the Flowchart block's integration case, run with an org chart);
- labels are not clipped when the page draws them with Arial.

`tests/chart/org-measure.mjs` (`npm run measure:org`) is the starting instrument: it already draws the fixtures with the candidate definition and fails over the cap or on a missing title. Phase 1 moves the definition into `org-source.js` and points the instrument at it. **If any case fails, stop**, write up what failed in `docs/STATUS.md`, and ask Brent before changing the layout or the limits.

**Phase 2: the model, checks and text version.** `Sanitizer`, `Checker`, `Renderer`, `templates/org-chart.php` and `style.css`, the Pest suite against the fixtures, and the axe-core and reflow check.

**Phase 3: the editor.** `index.js`: the entry list, the "Reports to" menus, save checks with `lockPostSaving`, the width warning, the starter templates and help text. Its gate is a scripted keyboard-only pass: insert a starter template, add an entry, point it at a manager, reorder, remove an entry others report to, and save, with no mouse.

**Phase 4: documentation and release.** The wiki pages (`Using-the-block.md` gains an org chart section, or a new `Using-the-org-chart-block.md` with its sidebar, Home and footer links; `Accessibility.md` gains the org chart results), the readme, and a release by Brent.

## 7. Acceptance criteria

**Fixtures** go in `tests/Fixtures/org-chart/`, a subfolder so the Flowchart block's fixture readers, which read only the top level, never see them. The four measuring fixtures exist already (50 entries each except `typical`, every field at its limit):

- `wide.json`: one top entry, every other entry reports to it;
- `deep.json`: a chain, each entry reporting to the one before;
- `bushy.json`: one top entry, four deputies, the rest shared among the deputies;
- `typical.json`: 12 entries in three levels, seven reporting to the top entry, one vacant;

and Phase 2 adds:

- `invalid.json`: two top entries, a "reports to" naming no entry, an entry reporting to itself, a loop of three, an empty title;
- `hostile.json`: script tags, quotes, brackets, `#`, backticks, `-->`, `<br>` and Mermaid keywords in every text field;
- `over-limit.json`: 32 entries and fields over their limits;
- `stale.json`: a stored chart whose fingerprint does not match the entries;
- `low-contrast.json`: a planted failure for the accessibility check.

**Must-pass cases:**

1. **[gate]** Phase 0: the Flowchart block's test counts, fingerprints and definitions are unchanged by the move.
2. **[gate]** `org-source.js` turns each fixture into its expected definition, and Mermaid parses it. For `hostile.json`, each label shows as typed apart from `encodeLabel`'s changes, a `<br>` typed in a field is not a line break, and the SVG holds no `script`, `foreignObject` or `on*` attribute. With `encodeLabel` switched off, the check fails.
3. **[gate]** `org-fingerprint.js` and `OrgChart\Fingerprint` agree on every fixture. Changing one `reportsTo` or one note changes the fingerprint; changing the intro does not. A hardcoded hash fails a second fixture.
4. **[gate]** At 30 entries every measuring fixture draws under 204,800 bytes, and at 40 entries `wide` and `bushy` are over it (the discriminating case: a check that never measured would pass both).
5. **[gate]** `ChartImage::forBlock()` with the org fingerprint returns null for a chart that is not base64, over the cap, not XML or not rooted at `svg`, and rendered `stale.json` shows the list and no chart.
6. `Checker` reports each problem in `invalid.json` once, naming the entry, and nothing for the valid fixtures. `Sanitizer` on `over-limit.json` keeps 30 entries and cuts each field to its limit, with a warning per change.
7. Rendered `typical.json` has a `<section>` labeled by its heading, a nested `<ul>` whose structure matches the reporting lines, and "Vacant" for the vacant entry.
8. Rendered `hostile.json` contains no unescaped `<script` and no broken attribute; the planted strings appear only as text.
9. The axe-core run reports no violations on every fixture but `low-contrast.json`, on all three backgrounds, at full width and 320 px; `low-contrast.json` reports at least one color-contrast violation.
10. At 320 px no fixture scrolls horizontally and the chart is hidden; under forced colors the chart is hidden.
11. The editor locks saving on each `invalid.json` problem, names the entry and the fix, and unlocks when it is fixed. It shows the width warning for `deep.json` at 6 entries on the Wide width and 4 on the Content width, and not for `typical.json` at either width.
12. The keyboard-only editor pass completes with no mouse use, and focus is never lost after a remove.
13. The download archive holds only the plugin's runtime files.

## 8. Risk register

| Risk | Likelihood | Impact | Mitigation |
| --- | --- | --- | --- |
| Moving the shared code changes the Flowchart block's output | Medium | High | Phase 0 is a gate with byte-identical fingerprints and definitions, and runs before any org chart code. |
| A wide unit draws a very tall chart (30 reports to one manager is about 9,700 px) | Medium | Low | The list carries everything; the wiki says a unit with many direct reports reads better as two blocks or as the list alone. |
| A deep chain makes the chart wider than the block, so its text shrinks | Low | Medium | The editor's width warning, with the drawn width and the suggestion to split the chart; past five levels on Wide or three on Content it always shows. |
| Long or adversarial text pushes a chart over the size cap below 30 entries | Low | Low | Existing behavior: the chart is not stored, the editor says so, and the list is published. |
| Editors put a person's phone, email or other contact details in the note | Medium | Low | The help text says what the second line is for (a credential, a location, "Interim"); the block shows only what is typed. |
| Charts go stale as people change jobs | High | Medium | The list is rendered from the entries; the wiki asks each department to name who keeps its chart current. |

## 9. Claim register

| Claim | Status | Source or check |
| --- | --- | --- |
| A `<br>` between separately encoded label parts draws as separate `tspan` rows with no `foreignObject` in Mermaid 12.4.1 with `htmlLabels: false` | Verified | Probe in Chrome against the committed build, recorded on #22 |
| The left-to-right sizes and widths in section 4 | Verified | `npm run measure:org` on the four fixtures, Chrome, Linux, 2026-12-16; it fails on a planted 40-entry limit and on labels with the title left out |
| Width grows with levels, not with reports, in a left-to-right chart | Verified for these fixtures | The same run: `wide` at 30 entries is 620 px, `deep` grows about 192 px per level |
| The page draws the labels with the same font metrics as Chrome on Linux | Assumed | Phase 1's clipping check on a UAMS 2020 theme page, macOS and Windows not yet measured |
| `ChartImage` can take the fingerprint from its caller without weakening the stale-chart check | Inferred | The check compares two strings; Phase 0 and case 5 prove it |

Check every **Assumed** and **Inferred** item before relying on it, and record the result in `docs/STATUS.md`.

## 10. Open questions

1. **The entry limit.** Default: 30. Raise only with a measurement; at 40 the cap is crossed.
2. **The width warning's threshold.** Default: warn whenever the drawn width exceeds the selected block width (1,020 px Wide, 630 px Content).
3. **The list format.** Default: "Title: Name", with the note on its own line, matching the knowledge base's text alternative pattern. Alternative: "Name, Title".
4. **One wiki page or two.** Default: a new `Using-the-org-chart-block.md`, linked from the sidebar and Home.

## 11. Handoff brief for Claude Code

**Start:** read `docs/SPEC.md`, this spec, `docs/DECISIONS.md`, `AGENTS.md` and the repository's rules. Keep `docs/STATUS.md` current with an org chart section.

**Stop and ask Brent before:**

- changing the layout, the entry limit or the field limits;
- changing an attribute's name or shape in either block's `block.json`;
- adding a dependency beyond those already approved;
- adding front-end JavaScript, an options page, a REST route or a database table;
- deciding an open question against its default;
- tagging or publishing a release.

**Guardrails:**

- Phase 0 ships on its own pull request, before any org chart code.
- Never hardcode a fixture's expected answer.
- Never print the stored SVG inline; it is shown only as an image.
- Parse the stored SVG with network access off and entities never substituted.
- Escape everything the template prints.
- Follow the repository's rules: a worktree slot, one issue per change, `Closes #N`, no push to `main`, no em dashes (U+2014) or emoji, American English, AP style for visitor-facing copy, and an impersonal voice in GitHub artifacts.

**Definition of done for v1:** the Pest, Node and integration suites pass; the axe-core and reflow check passes with its planted failure reported; the keyboard-only pass is recorded; the full gate passes; a manual check on a UAMS 2020 theme page with a real unit's org chart, at both widths on all three backgrounds, with NVDA or VoiceOver and 400% zoom, is recorded in `docs/STATUS.md` and the wiki's Accessibility page.
