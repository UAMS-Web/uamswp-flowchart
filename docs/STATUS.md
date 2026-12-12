# Build status

The running record the spec's handoff brief asks for: the phase, what passed, what is next and what is blocked. Newest phase last.

## Where things stand

- **Issue:** #6, on the branch `6-chart-pipeline`.
- **Phase:** 1, the chart pipeline (hard gate). Every gate case passes. Case 1 was revised on Dec. 12, 2026, after its entity codes proved not to decode in Mermaid 12.4.1 (see *Mermaid labels* and `docs/DECISIONS.md`); the project owner accepted the revised case over the HTML and CSS fallback. Phase 2 (#7) follows.

## Claim register checks

The spec's Assumed and Inferred claims (section 9), checked before the code that depends on them.

| Claim | Result | How it was checked |
| --- | --- | --- |
| Mermaid labels accept numeric entity codes such as `#35;` | **False** with `htmlLabels: false` | Rendered in Chrome with Mermaid 12.4.1: `#35;`, `#34;` and `#quot;` show as `&#35;`, `&#34;` and `&quot;`. Only `&amp;`, `&lt;`, `&gt;`, `#amp;` and `#lt;` decode. See *Mermaid labels*. |
| A browser runs no script and loads no external resource from an SVG used as an `<img>` | Confirmed in Chrome | `tests/chart/check.mjs` serves a page whose data-URI image carries a `script`, a CSS `@import`, an external `image` and an `onload`: the server receives no request from it. The same SVG opened as a document makes 4 requests (the control). |
| The `post` allowed-tags list has no SVG elements | Confirmed by effect | `tests/Integration/ChartStorageTest.php`: an SVG stored unencoded loses its markup on a save by a user without `unfiltered_html`, on a single site and a multisite. |
| An image keeps its own colors in forced colors mode | Not yet checked | Phase 2 (#7), with the forced colors rule in `style.css`. |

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
