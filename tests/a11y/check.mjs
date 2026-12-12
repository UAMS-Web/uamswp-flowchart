// Accessibility and reflow check for the rendered fixtures (docs/SPEC.md, section 7, cases 10 and 11).
//
// Opens every page tests/a11y/render.php wrote, at 1280 and 320 CSS pixels,
// and runs axe-core with the WCAG 2.0, 2.1 and 2.2 A and AA rules. Every page
// must report no violations and no horizontal scroll, except the planted
// low-contrast fixture, which must report a color-contrast violation: that
// shows the check can fail.
//
// The referral-chart pages carry a chart. It must be shown at 1280 pixels,
// hidden at 320, and hidden under forced colors. The forced-colors check first
// confirms the emulation is in effect (the page matches
// `(forced-colors: active)`), so a browser that ignores it cannot pass the check.
//
// playwright-core and axe-core are development dependencies: `npm ci` installs
// them. playwright-core brings no browser: Chrome comes from CHROME_PATH, or
// the first of google-chrome, chromium on PATH.
//
// Usage: node tests/a11y/check.mjs <pages-dir>
//        npm run a11y:check (reads build/a11y, where npm run a11y:render writes)
// Exit 0: all passed. 1: a check failed. 2: the check could not run.

import { readdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { execFileSync } from 'node:child_process';

const require = createRequire(join(process.cwd(), 'package.json'));
const dir = process.argv[2];

if (!dir) {
	console.error('Usage: node tests/a11y/check.mjs <pages-dir>');
	process.exit(2);
}

let chromium, axeSource;
try {
	({ chromium } = require('playwright-core'));
	axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
} catch {
	console.error('playwright-core or axe-core is missing: run npm ci');
	process.exit(2);
}

function findChrome() {
	if (process.env.CHROME_PATH) return process.env.CHROME_PATH;
	for (const name of ['google-chrome', 'chromium', 'chromium-browser']) {
		try {
			return execFileSync('which', [name], { encoding: 'utf8' }).trim();
		} catch {}
	}
	return null;
}

const executablePath = findChrome();
if (!executablePath) {
	console.error('No Chrome found: set CHROME_PATH.');
	process.exit(2);
}

const pages = readdirSync(dir).filter((f) => f.endsWith('.html')).sort();
const widths = [1280, 320];
console.log(`pages=${pages.length} widths=${widths.join(',')} checks=${pages.length * widths.length}`);

if (pages.length === 0) {
	console.error('No pages to check: run tests/a11y/render.php first.');
	process.exit(2);
}

const browser = await chromium.launch({ executablePath, args: ['--no-sandbox', '--allow-file-access-from-files'] });
let failures = 0;
let planted = 0;
let chartChecks = 0;

/**
 * Whether the chart figure is displayed, and whether its image loaded.
 */
async function chartState(page) {
	return page.evaluate(() => {
		const figure = document.querySelector('.uamswp-fc__chart');
		const image = figure?.querySelector('img');
		return {
			present: Boolean(figure),
			shown: Boolean(figure) && getComputedStyle(figure).display !== 'none' && figure.getBoundingClientRect().height > 0,
			loaded: Boolean(image) && image.complete && image.naturalWidth > 0,
		};
	});
}

for (const file of pages) {
	const expectFailure = file.startsWith('low-contrast--');
	const hasChart = file.startsWith('referral-chart--');

	for (const width of widths) {
		const page = await browser.newPage({ viewport: { width, height: 900 } });
		await page.goto(pathToFileURL(resolve(dir, file)).href);
		await page.addScriptTag({ content: axeSource });
		const result = await page.evaluate(() =>
			window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } })
		);
		const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
		const ids = result.violations.map((v) => `${v.id}(${v.nodes.length})`);
		const label = `${file} @${width}`;

		if (expectFailure) {
			if (result.violations.some((v) => v.id === 'color-contrast')) {
				planted++;
				console.log(`PLANTED ${label}: reported ${ids.join(' ')}`);
			} else {
				failures++;
				console.log(`FAIL ${label}: the planted low-contrast title was not reported`);
			}
		} else if (ids.length > 0) {
			failures++;
			console.log(`FAIL ${label}: ${ids.join(' ')}`);
			for (const v of result.violations) {
				for (const node of v.nodes.slice(0, 3)) console.log(`     ${v.id}: ${node.target.join(' ')} ${node.failureSummary?.split('\n')[1] ?? ''}`);
			}
		}

		if (overflow > 0) {
			failures++;
			console.log(`FAIL ${label}: scrolls horizontally by ${overflow}px`);
		}

		if (hasChart) {
			const state = await chartState(page);
			const wanted = width >= 1280;
			chartChecks++;
			if (!state.present || state.shown !== wanted || (wanted && !state.loaded)) {
				failures++;
				console.log(`FAIL ${label}: chart present=${state.present} shown=${state.shown} loaded=${state.loaded}, wanted shown=${wanted}`);
			} else {
				console.log(`CHART ${label}: shown=${state.shown}${wanted ? ` loaded=${state.loaded}` : ''}`);
			}

			if (wanted) {
				await page.emulateMedia({ forcedColors: 'active' });
				const active = await page.evaluate(() => matchMedia('(forced-colors: active)').matches);
				const forced = await chartState(page);
				chartChecks++;
				if (!active) {
					failures++;
					console.log(`FAIL ${label}: forced-colors emulation is not in effect, so the check cannot see`);
				} else if (forced.shown) {
					failures++;
					console.log(`FAIL ${label}: the chart is shown under forced colors`);
				} else {
					console.log(`FORCED ${label}: forced-colors matched, chart shown=${forced.shown}`);
				}
			}
		}

		await page.close();
	}
}

await browser.close();
const lowContrastChecks = pages.filter((f) => f.startsWith('low-contrast--')).length * widths.length;
const chartPages = pages.filter((f) => f.startsWith('referral-chart--')).length;
const wantedChartChecks = chartPages * (widths.length + 1);
console.log(`checked=${pages.length * widths.length} failures=${failures} planted-reported=${planted}/${lowContrastChecks} chart-checks=${chartChecks}/${wantedChartChecks}`);
process.exit(failures === 0 && planted === lowContrastChecks && lowContrastChecks > 0 && chartPages > 0 && chartChecks === wantedChartChecks ? 0 : 1);
