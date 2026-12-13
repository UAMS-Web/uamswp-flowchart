The Flowchart block is built to meet WCAG 2.1 AA on the White, Gray and Auto backgrounds. This page says how, what has been checked, and what has not been checked yet. The full contract is section 5 of the [build spec](https://github.com/UAMS-Web/uamswp-flowchart/blob/main/docs/SPEC.md#5-accessibility-contract).

## How the block works for readers

- **The numbered list carries everything.** Every step, detail, choice and target is in an ordered list, so the number a reader hears is the number used in "Go to step 4." Each jump is a link that names the step number and title.
- **The chart is a picture of the same steps.** It is an image with empty alt text inside a figure hidden from assistive technology, so a screen reader reads the list and not the chart.
- **The block is a section labeled by its title,** and the title's heading level is the editor's choice, from Heading 2 to Heading 5. Steps are not headings, so a long flowchart does not flood the page outline.
- **The chart gives way when it would not help.** When the block is narrower than 600 pixels, and under Windows high contrast (forced colors), the chart is hidden and the list remains.
- **Color carries nothing on its own.** Shape and text mark a decision in the chart, and the list says it in words. Text, borders and lines meet the contrast minimums on every background.
- **The page needs no JavaScript,** and nothing moves.

## The editor

- Every field is a labeled WordPress control. Add, move and remove are buttons whose names include the step: "Move step 3, 'Ask for a referral', up."
- The "Goes to" and "After this step" menus name steps by number and title, and the arrow keys change the choice in a menu instead of moving to the next field.
- While a check fails, the block lists each problem with a button to the step, and the save notice names the block and the problem.
- After a step is removed, focus moves to the previous step's title, or to **Add a step** when the first step was removed.

## Checked automatically

These run on every pull request or locally, and passed for v0.1.0:

| Check | What it covers | Result |
| --- | --- | --- |
| axe-core 4, WCAG 2.0, 2.1 and 2.2 A and AA rules | Every fixture, on all three backgrounds, at 1280 and 320 pixels | 72 pages checked, no failures; a planted low-contrast fixture is reported each run |
| Reflow | No sideways scrolling at 320 pixels; the chart hidden below a 600-pixel block | Passed |
| Forced colors | The chart hidden and the list shown | Passed |
| Keyboard-only editor pass (spec cases 12 and 13) | Insert a starter, add, point, reorder, remove and save with no mouse; the save lock and its notice | 42 checks, no failures |

## Checked by hand

The spec asks for these before the release. They need a person at a screen reader and a test site on the UAMS 2020 theme, and are tracked in [#17](https://github.com/UAMS-Web/uamswp-flowchart/issues/17). Results go in this table and in `docs/STATUS.md`.

| Check | Setup | Date | Result |
| --- | --- | --- | --- |
| A real process from one department, Wide and Content widths, White, Gray and Auto | UAMS 2020 theme test page | Not yet run | Not yet run |
| NVDA (Windows) or VoiceOver (macOS) reads the title, the steps, the choices and each "Go to step" link in order, and not the chart | | Not yet run | Not yet run |
| 400% zoom: nothing cut off, no sideways scrolling | | Not yet run | Not yet run |

A session with a department editor, to see whether the editor makes sense to someone outside the web team, is tracked in [#15](https://github.com/UAMS-Web/uamswp-flowchart/issues/15).

## Report a problem

Open an [issue](https://github.com/UAMS-Web/uamswp-flowchart/issues) with the page, the browser and any screen reader, what happened, and what you expected.
