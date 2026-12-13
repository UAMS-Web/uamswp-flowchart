// The editor checks in docs/SPEC.md section 7: case 13, a keyboard-only pass
// through the block editor, and case 12, the save lock and saving without a chart.
//
// Signs in to a disposable WordPress site with the plugin active and runs three
// passes, each on a new page so no unsaved post is left behind:
//
// 1. Keyboard only (case 13). Inserts the "Referral path" template by its slash
//    command, adds a step, moves it up, points a choice at it, adds and removes
//    a choice, removes a step another step points to (answering the question
//    the editor asks), fixes what the removal broke, and saves. After every
//    move and remove it checks where focus went. No mouse event is sent: every
//    action is page.keyboard. State is read with wp.data selectors, which only read.
// 2. The save lock (case 12). Sets the block to tests/Fixtures/invalid.json,
//    checks that saving is locked, that the notice names the block and the first
//    problem, and that the problems listed in the block are word for word the
//    ones the server's preview lists. It then fixes them one at a time and checks
//    the lock holds until the last is fixed. These attribute writes are not
//    keyboard actions; pass 1 is the keyboard pass.
// 3. No chart (case 12). Blocks the Mermaid file, inserts a template, and checks
//    the editor says the chart could not be drawn, saving is not locked, and the
//    post saves with no chart.
//
// Same tooling as check.mjs (playwright-core, installed by `npm ci`, and a
// Chrome). The site and its account are the caller's: never point this at a
// real site.
//
// Usage: FC_URL=http://localhost:8089 FC_USER=… FC_PASS=… npm run a11y:editor
// Exit 0: every step passed. 1: a step failed. 2: the check could not run.

import { createRequire } from 'node:module';
import { join } from 'node:path';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const require = createRequire(join(process.cwd(), 'package.json'));
let chromium;
try {
	({ chromium } = require('playwright-core'));
} catch {
	console.error('playwright-core is missing: run npm ci');
	process.exit(2);
}

const url = process.env.FC_URL;
const user = process.env.FC_USER;
const pass = process.env.FC_PASS;
if (!url || !user || !pass) {
	console.error('Set FC_URL, FC_USER and FC_PASS for a disposable test site.');
	process.exit(2);
}

const invalid = JSON.parse(readFileSync(join(process.cwd(), 'tests/Fixtures/invalid.json'), 'utf8'));
const executablePath = process.env.CHROME_PATH || execFileSync('which', ['google-chrome'], { encoding: 'utf8' }).trim();
const browser = await chromium.launch({ executablePath, args: ['--no-sandbox'] });
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
let page;
let failures = 0;
let steps = 0;
let presses = 0;
const pageErrors = [];

function check(name, ok, detail = '') {
	steps++;
	if (!ok) failures++;
	console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ': ' + detail : ''}`);
}

// What has focus, looking into the editor canvas iframe when focus is inside it.
async function active() {
	return page.evaluate(() => {
		let el = document.activeElement;
		let where = 'main';
		if (el && el.tagName === 'IFRAME' && el.contentDocument) {
			el = el.contentDocument.activeElement;
			where = 'canvas';
		}
		if (!el) return { where, id: '', name: '', tag: '', selected: '', dialog: false };
		const doc = el.ownerDocument;
		const labelled = el.id ? doc.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null;
		const name = el.getAttribute('aria-label') || (labelled ? labelled.textContent : '') || el.textContent || '';
		const selected = el.tagName === 'SELECT' && el.selectedIndex >= 0 ? el.options[el.selectedIndex].textContent : '';
		const dialog = !!el.closest('[role="dialog"], [role="alertdialog"]');
		return { where, id: el.id || '', name: name.trim(), tag: el.tagName, selected, dialog };
	});
}

// Press Tab (or Shift+Tab) until the focused element matches, up to a bound.
async function tabTo(test, description, { back = false, max = 250 } = {}) {
	for (let i = 0; i < max; i++) {
		const now = await active();
		if (test(now)) return now;
		await page.keyboard.press(back ? 'Shift+Tab' : 'Tab');
		presses++;
	}
	throw new Error(`Could not reach ${description} with the keyboard in ${max} presses`);
}

// In the focused menu, go to the first option, then press the down arrow until the chosen option's text matches.
async function choose(pattern, description) {
	await page.keyboard.press('Home');
	presses++;
	for (let i = 0; i < 30; i++) {
		const now = await active();
		if (pattern.test(now.selected)) return now;
		await page.keyboard.press('ArrowDown');
		presses++;
	}
	const last = await active();
	throw new Error(`Could not choose ${description} with the keyboard (focus on ${last.tag} ${last.id.replace(/^.*-step-/, "step-")}, showing "${last.selected}")`);
}

const idEnds = (suffix) => (a) => a.id.endsWith(suffix);

async function block() {
	return page.evaluate(() => {
		const found = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'uamswp/flowchart');
		return found ? { clientId: found.clientId, attributes: found.attributes } : null;
	});
}

async function lockState() {
	return page.evaluate(() => ({
		locked: wp.data.select('core/editor').isPostSavingLocked(),
		notice: (wp.data.select('core/notices').getNotices().find((n) => n.id.startsWith('uamswp-flowchart-')) || {}).content || '',
	}));
}

async function type(text) {
	await page.keyboard.type(text);
}

// A new page in the editor, with the welcome guide closed and the post title typed.
async function newPost(title) {
	page = await context.newPage();
	page.on('pageerror', (e) => pageErrors.push(e.message));
	await page.goto(`${url}/wp-admin/post-new.php?post_type=page`);
	await page.waitForFunction(() => window.wp && wp.data && wp.data.select('core/editor') && wp.data.select('core/block-editor'));
	// Close the welcome guide, which would otherwise hold focus. A preference set, not a click.
	await page.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
	await page.waitForTimeout(500);
	const canvas = page.frameLocator('iframe[name="editor-canvas"]');
	await canvas.locator('.editor-post-title__input, [aria-label="Add title"]').first().waitFor();
	await page.keyboard.press('Escape');
	await tabTo((a) => a.where === 'canvas' && /title/i.test(a.name), 'the post title', { max: 60 });
	await type(title);
	return canvas;
}

// Insert a template by its slash command on a new paragraph.
async function insertTemplate(name) {
	await page.keyboard.press('Enter');
	await type('/' + name);
	await page.waitForTimeout(1000);
	await page.keyboard.press('Enter');
	await page.waitForFunction(() => wp.data.select('core/block-editor').getBlocks().some((b) => b.name === 'uamswp/flowchart'));
}

async function saveWithKeyboard() {
	await page.keyboard.press('Control+s');
	presses++;
	await page.waitForFunction(() => {
		const editor = wp.data.select('core/editor');
		return !editor.isSavingPost() && editor.getCurrentPostId() && !editor.isEditedPostDirty();
	}, null, { timeout: 30000 });
	return page.evaluate(() => wp.data.select('core/editor').didPostSaveRequestSucceed());
}

// The Flowchart block's attributes as saved, read back from the server.
async function savedAttributes() {
	return page.evaluate(async () => {
		const id = wp.data.select('core/editor').getCurrentPostId();
		const post = await wp.apiFetch({ path: `/wp/v2/pages/${id}?context=edit` });
		const found = wp.blocks.parse(post.content.raw).find((b) => b.name === 'uamswp/flowchart');
		return found ? found.attributes : null;
	});
}

try {
	// Sign in with the keyboard.
	page = await context.newPage();
	await page.goto(`${url}/wp-login.php`);
	// The login page focuses and selects the user name field shortly after it
	// loads; typing before that would be overwritten.
	await page.waitForTimeout(800);
	await page.focus('#user_login');
	await type(user);
	await page.keyboard.press('Tab');
	await type(pass);
	await page.keyboard.press('Enter');
	await page.waitForURL(/wp-admin/);
	await page.close();

	// Pass 1: keyboard only (case 13).
	console.log('Pass 1: keyboard only');
	const canvas = await newPost('Flowchart keyboard pass');
	await insertTemplate('referral path');
	let current = await block();
	check('the slash command inserts the Referral path template', current.attributes.steps.length === 4 && current.attributes.title === 'Getting a referral to a specialist', current.attributes.title);
	await page.waitForFunction(() => wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'uamswp/flowchart').attributes.chart !== '', null, { timeout: 20000 });
	check('the template draws its chart', true);
	let state = await lockState();
	check('a valid template does not lock saving', state.locked === false);

	// Add a step.
	await tabTo(idEnds('-add-step'), 'Add a step');
	await page.keyboard.press('Enter');
	await page.waitForTimeout(200);
	let a = await active();
	check('adding a step focuses its title', a.id.endsWith('-step-4-title'), a.id);
	await type('Bring your insurance card');

	// Move it above "Schedule your visit", where nothing leads to it.
	a = await tabTo(idEnds('-step-4-up'), 'Move up on step 5');
	check('the move button names its step', a.name === "Move step 5, 'Bring your insurance card', up", a.name);
	await page.keyboard.press('Enter');
	await page.waitForTimeout(200);
	a = await active();
	current = await block();
	check('moving up reorders the steps', current.attributes.steps.map((s) => s.title).join('|') === 'Talk to your primary care provider|Do you have a referral?|Ask for a referral|Bring your insurance card|Schedule your visit');
	check('focus follows the moved step', a.id.endsWith('-step-3-up') && a.name === "Move step 4, 'Bring your insurance card', up", `${a.id} "${a.name}"`);
	state = await lockState();
	check('an unreachable step locks saving', state.locked === true);
	check('the notice names the block and the problem', /^The Flowchart block 'Getting a referral to a specialist' cannot be saved yet\. Step 4, 'Bring your insurance card', cannot be reached from step 1\./.test(state.notice), state.notice);

	// Point the "Yes" choice of step 2 at it.
	await tabTo(idEnds('-step-1-choice-0-target'), 'Goes to on choice 1 of step 2', { back: true });
	a = await choose(/^Step 4: Bring your insurance card$/, 'step 4');
	await page.waitForTimeout(400);
	current = await block();
	const added = current.attributes.steps[3].id;
	check('a choice points at the new step by its id', current.attributes.steps[1].choices[0].target === added, current.attributes.steps[1].choices[0].target);
	state = await lockState();
	check('pointing a choice at the step unlocks saving', state.locked === false, state.notice);

	// Add a choice, then remove it.
	await tabTo(idEnds('-step-1-add-choice'), 'Add a choice on step 2');
	a = await active();
	check('the add button names its step', a.name === "Add a choice to step 2, 'Do you have a referral?'", a.name);
	await page.keyboard.press('Enter');
	await page.waitForTimeout(200);
	a = await active();
	check('adding a choice focuses its label', a.id.endsWith('-step-1-choice-2-label'), a.id);
	await type('Not sure');
	a = await tabTo(idEnds('-step-1-choice-2-remove'), 'Remove on choice 3');
	check('the remove button names the choice and its step', a.name === "Remove choice 3 of step 2, 'Do you have a referral?'", a.name);
	await page.keyboard.press('Enter');
	await page.waitForTimeout(200);
	a = await active();
	current = await block();
	check('removing drops the choice', current.attributes.steps[1].choices.length === 2);
	check("after a remove, focus goes to the previous choice's label", a.id.endsWith('-step-1-choice-1-label'), a.id);

	// Remove step 3, which the "No" choice points to. The editor asks first.
	a = await tabTo(idEnds('-step-2-remove'), 'Remove on step 3');
	check('the remove button names its step', a.name === "Remove step 3, 'Ask for a referral'", a.name);
	await page.keyboard.press('Enter');
	await page.waitForTimeout(400);
	a = await active();
	const question = await page.evaluate(() => (document.querySelector('.components-modal__content') || {}).textContent || '');
	check('removing a step another step points to asks first', /Step 3, 'Ask for a referral' is where step 2 leads\. Remove it anyway\?/.test(question), question);
	check('the question takes focus', a.where === 'main' && a.dialog, `${a.where} ${a.tag}`);

	// Keep it, once: focus returns to the remove button.
	await tabTo((x) => x.name === 'Keep it', 'Keep it');
	await page.keyboard.press('Enter');
	await page.waitForTimeout(300);
	a = await active();
	current = await block();
	check('keeping the step changes nothing', current.attributes.steps.length === 5);
	check('after keeping it, focus returns to the remove button', a.id.endsWith('-step-2-remove'), a.id);

	// Then remove it.
	await page.keyboard.press('Enter');
	await page.waitForTimeout(400);
	await tabTo((x) => x.name === 'Remove the step', 'Remove the step');
	await page.keyboard.press('Enter');
	await page.waitForTimeout(400);
	a = await active();
	current = await block();
	check('removing drops the step', current.attributes.steps.length === 4 && !current.attributes.steps.some((s) => s.title === 'Ask for a referral'));
	check('the choice that pointed at it loses its target', current.attributes.steps[1].choices[1].target === '');
	check("after a remove, focus goes to the previous step's title", a.where === 'canvas' && a.id.endsWith('-step-1-title'), `${a.where} ${a.id}`);
	state = await lockState();
	check('the choice with no target locks saving', state.locked === true && /Choice 2 of step 2, 'Do you have a referral\?', does not go to a step\. Choose one\./.test(state.notice), state.notice);

	// Point "No" at step 1, so the reader talks to their provider again.
	await tabTo(idEnds('-step-1-choice-1-target'), 'Goes to on choice 2 of step 2');
	await choose(/^Step 1: Talk to your primary care provider$/, 'step 1');
	await page.waitForTimeout(400);
	state = await lockState();
	check('fixing the choice unlocks saving', state.locked === false, state.notice);

	await page.waitForFunction(() => {
		const found = wp.data.select('core/block-editor').getBlocks().find((b) => b.name === 'uamswp/flowchart');
		return found.attributes.chart !== '';
	}, null, { timeout: 20000 });
	const saved = await saveWithKeyboard();
	check('the post saves from the keyboard', saved === true);
	const stored = await savedAttributes();
	check('the saved steps are the edited ones', stored && stored.steps.map((s) => s.title).join('|') === 'Talk to your primary care provider|Do you have a referral?|Bring your insurance card|Schedule your visit');
	const fingerprint = await page.evaluate((steps) => window.uamswpFlowchart.fingerprint(steps), stored.steps);
	check('the saved chart matches the saved steps', stored.chart !== '' && stored.chartFingerprint === fingerprint);
	check(`no mouse was used (${presses} key presses)`, true);
	await page.close();

	// Pass 2: the save lock on each problem in invalid.json (case 12).
	console.log('Pass 2: the save lock');
	const canvas2 = await newPost('Flowchart save lock');
	await insertTemplate('simple process');
	current = await block();
	await page.evaluate(({ clientId, attributes }) => wp.data.dispatch('core/block-editor').updateBlockAttributes(clientId, attributes), { clientId: current.clientId, attributes: invalid });
	await page.waitForTimeout(600);
	state = await lockState();
	check('invalid.json locks saving', state.locked === true);
	check('the notice names the block, the first problem and how many more', /^The Flowchart block 'A flowchart with problems' cannot be saved yet\. Choice 2 of step 2, 'Choose a path', does not go to a step\. Choose one\. 3 more problems are listed in the block\.$/.test(state.notice), state.notice);
	const listed = await canvas2.locator('.uamswp-fc-editor__problem').allTextContents();
	await canvas2.locator('.uamswp-fc__notes li').first().waitFor({ timeout: 20000 });
	await page.waitForTimeout(500);
	const server = await canvas2.locator('.uamswp-fc__notes li').allTextContents();
	check('the block lists four problems', listed.length === 4, listed.join(' | '));
	check("the editor's problems match the server's word for word", JSON.stringify(listed) === JSON.stringify(server), `editor ${JSON.stringify(listed)} server ${JSON.stringify(server)}`);

	// Each fix and what is left after it. Pointing choice 2 at step 5 fixes two
	// problems at once: the choice's target, and step 5 being unreachable.
	const fixes = [
		['choice 2 of step 2 goes to step 5', (s) => { s[1].choices[1].target = 'v5'; }, 2],
		['step 3 gets a second choice', (s) => { s[2].choices.push({ label: 'Or this', target: 'v5' }); }, 1],
		['step 4 gets a title', (s) => { s[3].title = 'Done'; }, 0],
	];
	const fixed = JSON.parse(JSON.stringify(invalid.steps));
	for (const [name, fix, expectLeft] of fixes) {
		fix(fixed);
		await page.evaluate(({ clientId, steps: next }) => wp.data.dispatch('core/block-editor').updateBlockAttributes(clientId, { steps: next }), { clientId: current.clientId, steps: fixed });
		await page.waitForTimeout(400);
		state = await lockState();
		const left = await canvas2.locator('.uamswp-fc-editor__problem').count();
		const expected = expectLeft > 0 ? `saving stays locked with ${expectLeft} left` : 'saving unlocks';
		check(`after "${name}", ${expected}`, state.locked === (expectLeft > 0) && left === expectLeft, `locked ${state.locked}, ${left} left`);
	}
	await page.close();

	// Pass 3: Mermaid does not load (case 12).
	console.log('Pass 3: no chart');
	await context.route('**/assets/vendor/mermaid/mermaid.min.js*', (route) => route.abort());
	const canvas3 = await newPost('Flowchart with no chart');
	await insertTemplate('yes or no decision');
	await canvas3.locator('.uamswp-fc-editor__chart-notice').waitFor({ timeout: 20000 });
	const notice = await canvas3.locator('.uamswp-fc-editor__chart-notice').textContent();
	check('the editor says the chart could not be drawn', /The chart could not be drawn\. The page can still be saved/.test(notice), notice);
	state = await lockState();
	check('a chart that could not be drawn does not lock saving', state.locked === false);
	check('the post saves', (await saveWithKeyboard()) === true);
	const noChart = await savedAttributes();
	check('the saved block has steps and no chart', noChart && noChart.steps.length === 3 && noChart.chart === '' && noChart.chartFingerprint === '');
	await context.unroute('**/assets/vendor/mermaid/mermaid.min.js*');
	await page.close();

	check('no script error on any page', pageErrors.length === 0, pageErrors.join(' | '));
} catch (error) {
	console.error(`FAIL the pass stopped: ${error.message}`);
	failures++;
}

await browser.close();
console.log(`\n${steps} checks, ${failures} failed.`);
process.exit(failures === 0 ? 0 : 1);
