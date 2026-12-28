# Decision log

The canonical record of why the template is the way it is: the reasoning and the rejected alternatives behind decisions that have closed. It guards against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question or picking an approach, check here first.

**When a decision closes, record the verdict in both places.** Here (the cross-ticket index) and in the GitHub issue's `## Decision` section (the per-ticket record).

## How to add an entry

Entries run oldest first, so a new entry is appended to the end of the file. Every heading is `## YYYY-MM-DD`, a space, and a short title, with exactly one blank line above it.

```markdown
## YYYY-MM-DD <short decision title> (<#issue or area>)

**Decision.** <what was decided>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the docs/ companion or the GitHub issue>
```

## 2026-10-30 First version of the template (#1)

**Decision.** A plugin made from the template is public by default, with checks in GitHub Actions; the README documents the switch to the shared local CI runner for a private plugin. Sites deploy a branch through WP Pusher, so runtime libraries are committed and nothing is built at deploy time; a script builds the upload ZIP and a workflow attaches it to a GitHub release, with no `dist/` directory committed. The release workflow, `release.yml`, builds it.

**Why.** Most new plugins are expected to be public, where Actions minutes are free. A branch install needs no build step, and a release ZIP serves a manual upload.

**Rejected.** Private by default with the local CI runner (kept as the documented switch). A committed `dist/` ZIP (every change to a packaged file conflicts on the binary). Branch only with no ZIP (no artifact for a manual upload). Deriving the template from `UAMS-Web/uamswp-search` (carries that plugin's code and history into every new plugin).

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/1

## 2026-10-31 Choices the build made (#1)

**Decision.**

- **Names.** Slug and text domain `uams-plugin-template`, namespace `UAMSWeb\PluginTemplate`, prefix `uams_plugin_template` (constants `UAMS_PLUGIN_TEMPLATE_`). The README lists every place to rename.
- **WordPress pin.** The integration suite pins `wp-phpunit` `~7.0.0` and CI downloads WordPress 7.0.8: two UAMS sites (`uamshealth.com`, `medicine.uams.edu`) served core asset version `7.0.8` on 2026-10-31. `uams.edu` hides its version and was not measured. The header's `Requires at least` was 6.9 here; the 2026-11-02 entry below lowers it to 6.8.
- **No Composer autoloader at runtime.** The plugin loads its classes with a small PSR-4 autoloader in `includes/autoload.php`, so the deployed branch needs no `vendor/` directory. Composer holds development tools only.
- **The archive check is a copy.** This repository is not a sync target, so `scripts/check-download-archive.mjs` is a verbatim copy of the shared download-archive check. A plugin that onboards to the sync takes the synced copy and may delete this one.
- **No shared sync files.** The template carries no `.claude/`, `.agents/` or `.cursor/` files: the sync delivers them when a plugin is onboarded.
- **Multisite.** The integration suite runs in Actions both as a single site and as a multisite (`WP_MULTISITE=1`).

**Why.** Each follows from the ticket's decision and the shared WordPress standard.

**Rejected.** Pinning WordPress 7.1, the latest, because the measured sites run 7.0.8. Committing Composer's `vendor/` for the autoloader, which would put development tooling beside runtime code.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/1

## 2026-10-31 WordPress.org directory guidelines the template leaves out (#1)

**Decision.** The directory guidelines bind only plugins published on WordPress.org, which these are not. The template follows the ones that are also good practice: no bundled libraries WordPress already ships, no remote code, local assets. It leaves out:

- **The `readme.txt` `Contributors` list naming WordPress.org accounts.** It names `uams`, a placeholder, because no plugin here is published there.
- **WordPress.org's rule against a plugin updating itself from outside the directory.** `Update URI: false` blocks updates from the directory, and updates arrive by WP Pusher or a manual ZIP upload.
- **The 64-character plugin-slug and trademark review.** A UAMS plugin's name is the institution's own.
- **A `languages/` folder left to WordPress.org's translation service.** The plugin loads its own translations with `load_plugin_textdomain()`, which WordPress.org plugins no longer need.

**Why.** Following them would add steps with no reader.

**Rejected.** Treating the directory guidelines as binding for every plugin.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/1

## 2026-11-02 WordPress floor 6.8 and stubs pinned to it (#6)

**Decision.**

- **The floor is WordPress 6.8.** The plugin header's and `readme.txt`'s `Requires at least` say 6.8.
- **The stubs match the floor.** `php-stubs/wordpress-stubs` is required as `~6.8.0`, so PHPStan checks the example code against the oldest supported WordPress and rejects a function 6.8 lacks. `.github/dependabot.yml` ignores stub updates of 6.9.0 and later, so they move only when the floor does.
- **The integration suite is unchanged.** It stays on `wp-phpunit` `~7.0.0` and WordPress 7.0.8, the version most sites run.
- **Site versions, read with `wp core version` on both hosting servers on 2026-11-02.** Most sites run WordPress 7.0.8 (`uamshealth.com`, `medicine.uams.edu` and 25 others), `web.uams.edu` runs 7.0.7, and `news.uams.edu` and `idhi.uams.edu` run 6.8.12.

**Why.** A 6.9 floor did not promise to work on the two sites still on 6.8.12, and a stubs range reaching past the floor let static analysis accept functions those sites lack. The lock held 6.9.4, and Dependabot's #4 would have moved it to 7.1.2, ahead of every production site.

**Rejected.** Leaving the floor at 6.9, which excludes two production sites. Following the latest stubs, which checks the code against a WordPress no site runs.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/6

## 2026-11-02 Required checks on the template come from atomic rulesets (#9)

**Decision.** The template belongs to no ruleset family and takes the `required_checks` property with both values, `ci-aggregate` and `pr-body`, so its default branch requires three status check contexts:

- **`CI`**, from organization ruleset `26449830` (`ci-aggregate`). It is the final job of `ci.yml`, which needs every other job, runs `if: always()` and fails unless each needed job succeeded.
- **`Attribution footer` and `Closing keywords`**, from organization ruleset `26449671` (`pr-body`).

`Aggregate needs` fails a pull request that leaves a job out of the `CI` needs list, so a job added or renamed later needs no ruleset edit. The per-job required-checks guard (`check-required-checks.mjs --strict`) is not delivered to the template and is retired for every repository that takes `ci-aggregate`.

**Why.** Naming each job in a ruleset makes a renamed job block every merge until the ruleset is edited, and a skipped job counts as passing. One aggregate context moves that check into `ci.yml`, where the change that adds a job also updates the list. The guard compared reported job names with the ruleset, which is the wrong comparison once only three names are required: it reports every job as not required. A required context that nothing reports blocks the next pull request loudly, and `Aggregate needs` covers a job left out of `CI`, so the guard checks nothing the aggregate does not.

**Rejected.** A `plugin` ruleset family. Naming each job in a ruleset. A ruleset on this repository alone. Keeping the per-job guard beside the aggregate.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/9

## 2026-11-08 The template's `ci.yml` calls the shared chain (#19)

**Decision.** `ci.yml` is the shared caller: one `checks` job calls `UAMS-Web/uams-ci-workflows` with `linux-only: true`, `mutate: false`, `mutate-ignore-paths: includes`, the `floor-lint`, `download-archive` and `phpcs` jobs on, and `pest-command: composer test:unit`. `integration` stays in `ci.yml` as a plain job, and `CI` needs `checks` and `integration`. The call is pinned to commit `200584d8864e515a8f4801851fdf0cf6ae72e523`, the first to carry the plugin inputs, because the newest tag, `v0.8.0`, predates them. The setup action's `integration` input now defaults to `'true'`, because the chain's PHPStan job calls the action without it and cannot run without the integration suite's dependencies.

**Why.** One CI definition serves every repository, so a plugin made from the template no longer starts on a copy that drifts. The integration matrix needs a MySQL service and a WordPress download that the chain does not carry, so it stays beside the call.

**Rejected.** Moving `integration` into the chain. Keeping the template's own copy of the checks. Passing `integration: 'true'` through the chain, which has no such input.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/19

## 2026-11-12 The template's `checks` call runs all three operating systems and mutation testing (#30)

**Superseded in part.** The operating systems: see the entry of 2026-12-26 (#49). Mutation testing stays on.

**Decision.** The `checks` call drops `linux-only: true` and `mutate: false`, so the chain runs its Linux, Windows and macOS legs and its mutation job. The pin moves from commit `200584d8864e515a8f4801851fdf0cf6ae72e523` to the tag `v0.10.1`, which carries the plugin inputs. The other inputs are unchanged. This supersedes the `linux-only`, `mutate` and pin parts of the entry of 2026-11-08 (#19).

**Why.** The check in `UAMS-Web/uams-ci-workflows#39` reads the template's CI run at each new release and needs every job the chain defines to have run. A tag is also a pin that a newer-chain change can move deliberately, where a bare commit cannot be told from an arbitrary one.

**Rejected.** Keeping Linux only, which leaves the Windows and macOS legs unexercised by the one repository every plugin starts from. Keeping the bare commit, now that a tag carries the inputs.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/30

## 2026-11-14 The template checks each chain release's runner legs with `legs` (#32)

**Superseded.** See the entry of 2026-12-26 (#49).

**Decision.** `ci.yml` gains a `legs` job that calls `UAMS-Web/uams-ci-workflows/.github/workflows/runner-legs.yml` with `needs: [checks]`, `if: always()` and read permissions on contents, actions and checks. Both pins, the `checks` call and `legs`, move to the tag `v0.11.1`, the first to carry a working `runner-legs.yml` (`v0.11.0` carries it but reads an empty `github.job_workflow_sha`, `UAMS-Web/uams-ci-workflows#49`), and must name the same commit. `CI` needs `checks`, `legs` and `integration`.

**Why.** Since #30 the `checks` call runs every job classified for three runners on all three, so its run on the bump to each new tag is the proof that the release runs each job where its classification says. That proof needs a job that reads the run and fails on a missing leg (`UAMS-Web/uams-ci-workflows#39`). `if: always()` makes it read a run whose chain failed, because a job skipped by a failed dependency is a missing leg.

**Rejected.** Pinning `legs` to a different tag than `checks`, which the check rejects because the classification it reads would not be the one that ran. Leaving `legs` out of the `needs:` of `CI`, which would let a failed leg check merge.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/32

## 2026-11-18 The spell check runs from a root `package.json` (#42)

**Decision.** The template checks its spelling with cspell through the shared `spell-check` skill's setup: `cspell.json` and `project-words.txt` at the root, `scripts/spell.mjs`, a root `package.json` whose only development dependency is `cspell` (pinned to `10.4.0`), a committed `package-lock.json`, and a `spell` job in `ci.yml` that runs `npm ci` and `npm run spell` and is in the `needs:` of `CI`. Dependabot watches the npm ecosystem. The project owner chose this route on 2026-11-18.

**Why.** The `american-english-prose` rule and the pull-request workflow assume a spell check, and the template had none. The skill's route makes the local run and the Actions job the same command. The download keep-list already leaves `package.json`, the lock file and `scripts/` out of the plugin download.

**Rejected.** Running a pinned `npx cspell` with no `package.json`, which adds nothing to the dependencies but departs from the shared skill and leaves Dependabot nothing to update. Leaving the template without a spell check.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/42

## 2026-12-02 The template defines `composer mutate`, and mutation testing stays on (#73)

**Decision.** `composer.json` gains a `mutate` script, `pest --mutate --path=includes`, which the chain's `mutate` job calls as `composer mutate -- --min=100` on a full pass and with `--path=<changed files>` on a pull request or push. A later `--path` replaces the script's own, so a changed-file run mutates only those files. The one mutant the Unit suite cannot reach, the file-scope `defined('ABSPATH') || exit;` guard in `includes/autoload.php`, which runs once in the Unit bootstrap before coverage starts, carries a `@pest-mutate-ignore` annotation with its reason. `mutate: false` is not restored.

**Why.** The entry of 2026-11-12 (#30) turned mutation testing on but the template had no `mutate` script, so the job failed with `Command "mutate" is not defined.` on any run that mutated a file, and a pull request that changed plugin PHP would have failed. A plugin made from the template inherits the script and the annotation convention instead of finding the gap on its first PHP change.

**Rejected.** Turning the job off with `mutate: false`, which removes mutation testing from the one repository every plugin starts from. Naming each Unit test file in the script: a run over `includes` already maps each mutant to the tests that cover it.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/73

## 2026-12-03 The template's `ci.yml` reads `RUN_REMOTE_CI` (#80)

**Decision.** In a private repository, `checks`, `legs`, `integration` and `spell` run only while the organization variable `RUN_REMOTE_CI` is `true`; otherwise they are skipped and `CI` succeeds after printing that no chain ran. A public repository, which does not receive the variable, runs them on every pull request. The condition is `!github.event.repository.private || vars.RUN_REMOTE_CI == 'true'`. A private repository does not require `CI` while the variable is off. This changes the switch the entry of 2026-10-30 (#1) records for a private plugin: the workflow stays, where the wiki page had said to delete it. It also adds the one exception to the rule in the entry of 2026-11-02 (#9) that `CI` fails unless every needed job succeeded.

**Why.** A private repository made from the template ran the whole chain on every push and pull request although the organization variable was off. The project owner chose to have the template read the variable (`UAMS-Web/uams-claude-skills#1016`).

**Rejected.** Testing `vars.RUN_REMOTE_CI == 'true'` alone, which skips the chain in a public repository, where the variable is absent. Testing `!= 'false'` as the pull-request-body workflow does, which runs the chain in a private repository the variable was never shared with. Deleting or disabling `ci.yml` by hand in each private repository.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/80

## 2026-12-06 Two `arch()` rules over `includes/` (#90)

**Decision.** `tests/Unit/ArchTest.php` adds two Pest architecture rules over the shipped code: no `die`, `eval`, `var_dump`, `print_r`, `dd` or `dump` call, and `declare(strict_types=1)` in every class file under `UAMSWeb\PluginTemplate`. `composer.json` maps that namespace to `includes/` under `autoload-dev`, which the rules need. No rule on WordPress-free namespaces or on `final` classes is adopted.

**Why.** Both rules pass today and each fails on a planted violation in `includes/Plugin.php` (a `var_dump(1)`, an `eval("1;")`, a removed `declare(strict_types=1);`). `exit` is not banned: `defined('ABSPATH') || exit;` is the standard WordPress guard in shipped files. Without the `autoload-dev` line the rules pass over no code, which a first run showed: a planted `var_dump` and a non-final class both left the suite green until `includes/` was mapped. Pest 5.3.7 and `pest-plugin-arch` 5.0.0 (`composer.lock`) support every expectation used.

**Rejected.** A rule keeping a namespace free of WordPress functions: every class here (`Plugin`, `Settings`) is WordPress glue by design, so there is nothing to protect. `toBeFinal`: both classes are already final, but a template author may reasonably want an extendable class. The chained form `arch('name')->expect(...)`: PHPStan reports `method.notFound` on it; the closure form with a statement body passes PHPStan and counts its assertions (a returned arrow function reported the test as risky).

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/90

## 2026-12-11 The Flowchart block: steps as data, Mermaid at save, department editors, public before the build (#1)

**Decision.**

- **Editors fill in steps; they never draw.** The block stores a title and an ordered list of steps (title, details, "Next step" or "Decision", and choices that point to other steps). The text version and the chart are both drawn from those steps.
- **The chart is drawn by Mermaid when the post is saved.** The editor generates a Mermaid definition from the steps, renders it to SVG, and stores it base64-encoded in a block attribute with a fingerprint of the steps it was drawn from. The page shows it as a decorative `<img>` data URI only when the fingerprint matches, so the published page runs no script and a stale chart is never shown.
- **Department editors are in the audience**, not only the web team. The editor carries starter templates, help text on every field and plain error messages.
- **The repository goes public once the template rename and the repository settings are done**, before build work starts.
- `docs/SPEC.md` carries the data model, the save-time checks, the text version markup, the chart pipeline and the accessibility contract.

**Why.** Referral and intake processes branch and rejoin, which Mermaid lays out automatically and hand-built HTML boxes would not. The steps are the stored data, so the chart is an output that can be regenerated or replaced without editors redoing their content. Storing the SVG as markup would not survive a save by anyone without `unfiltered_html`, which on a multisite is everyone but super admins, because WordPress runs block attribute strings through `wp_kses`; base64 holds no markup for it to strip, and showing the SVG only as an image keeps a tampered attribute from running script. The step-field design exists so non-technical editors can use it, and the added guidance is small. A public repository runs CI on every pull request at no cost from the first build pull request.

**Rejected.** HTML and CSS boxes and arrows (branches that rejoin and loops need hand-built layout; kept as the fallback if the chart pipeline fails its gate). Storing the SVG as markup in the post (stripped on save by `wp_kses`). Widening the `post` allowed-tags list to admit SVG (changes what every editor can put in every post). Inline SVG on the page (a tampered attribute could reach the page's script and styles). The web team as the only audience. Keeping the repository private until the block works (the local runner as the only gate).

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/1 and `docs/SPEC.md`

## 2026-12-12 Chart labels written as typed, not as entity codes; two test dependencies (#6)

**Decision.**

- **Phase 1 gate case 1 is revised and passes.** A label is written as typed inside double quotes, with only what Mermaid would read as syntax changed (straight quotes to curly quotes, `<` and `>` to `‹` and `›`, word joiners in `%%`, a leading backtick and entity-like text, control characters to spaces). The case now requires that Mermaid parses every fixture and every printable ASCII character in a title, that each label shows as typed apart from those changes, and that no chart holds a `script`, `foreignObject` or `on*` attribute.
- **`playwright-core` 1.66.1 (1.66.0 until 2026-12-27) and `axe-core` 4.14.1 are approved as development dependencies.** They drive the chart check and the accessibility check in Chrome, locally and in CI, and are not in the download.

**Why.** The case's original wording rested on an assumption the gate disproved: with `htmlLabels: false`, which keeps `foreignObject` out of the chart, Mermaid 12.4.1 shows `#35;` and the like as typed, so "Call #5" would read "Call &#35;5". `&lt;` does decode, but Mermaid breaks a long word one character at a time and an entity split across two lines shows as typed. What the case protects, that no title can change the diagram's syntax or put markup in the chart, is checked directly, and the check fails when the label rules are switched off. The two packages are the versions the Infographic uses, and the spec's checks name both tools.

**Rejected.** Falling back to an HTML and CSS chart: the pipeline works, and the fallback would rebuild the layout Mermaid does for branches that rejoin. Removing punctuation from chart labels: the chart would read differently from the list for no gain in safety. HTML labels (`htmlLabels: true`): they put `foreignObject` in the SVG, which the spec rules out.

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/6 and https://github.com/UAMS-Web/uamswp-flowchart/pull/13

## 2026-12-13 Org charts are a second block in this plugin, and their chart image stays decorative (#20)

**Decision.**

- **An org chart is a second block, `uamswp/org-chart`, in this plugin.** It has its own data (a person or role, a title and one "reports to"), its own save checks (one top entry, no circular reporting, every "reports to" names an entry in the block), a nested bulleted list as its text version, and its own editor. It shares the chart pipeline with `uamswp/flowchart`: the Mermaid drawing at save, base64 storage, the decode and size checks on the page, the fingerprint and the editor bundle.
- **The chart image keeps `alt=""`**, in both blocks. The text version beside it carries the same content, so the picture is decorative and a screen reader reads the list once.

**Why.** The two blocks share the hard part, the pipeline proven in #6, and little else: a flowchart is long and loops, an org chart is wide and never loops, and their checks and text versions differ. One plugin ships the 5.8 MB editor bundle once. A mode switch inside the Flowchart block would make every field, help text and check conditional for department editors. Alt text that described the chart would read the same content to a screen reader twice.

**Rejected.** A mode of `uamswp/flowchart` (every field and check conditional on the mode). A separate plugin (its own releases, and the pipeline copied or moved into a shared package). Meaningful alt text on the chart, as the knowledge base article "Organizing your Org Charts" asks for (the list beside it already says the same thing); the article is brought into line with the blocks in #23.

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/20; the build spec is #22

## 2026-12-16 The org chart is drawn left to right, always, with at most 30 entries (#22)

**Decision.**

- **`uamswp/org-chart` draws its chart as a Mermaid `flowchart LR`**, whatever the chart's shape, with each box holding the title, the name (or "Vacant") and the second line on separate rows.
- **A block holds at most 30 entries**, with a title of up to 80 characters, a name of up to 60 and a second line of up to 60.
- **The editor warns when the drawn chart is wider than the block**, which a left-to-right chart reaches only past five levels on the Wide width or three on the Content width.

**Why.** Measured in Chrome with the committed Mermaid 12.4.1 build, the Flowchart block's configuration and every field at its limit (`npm run measure:org`). A left-to-right chart's width grows with its depth, not with how many people report to one manager: 30 reports to one manager draw 620 px wide, and the 12-entry college example 592 px, so both show at full size on the Content width. Drawn top to bottom, the same 12 entries are 1,512 px wide and their text shrinks to 67% on the Wide width and 42% on the Content width; 12 reports to one manager are 2,088 px wide. Size is about 5.3 KB per entry either way: at 30 entries the largest chart is 161,034 bytes, 79% of the 204,800-byte cap, and at 40 two shapes are over it.

**Rejected.** Top to bottom always: the common shape, a manager with several reports, shrinks below readable size at either width. Choosing the direction from the chart's shape: two layouts to test and support, and adding one entry could flip a published chart from one to the other. Stacking each manager's reports in columns (Mermaid subgraphs): a 21-entry chart with four deputies was still 3,048 px wide. A limit of 40 entries: over the cap for wide and bushy charts.

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/22; the build is specified in `docs/ORG-CHART-SPEC.md`

## 2026-12-26 The jobs follow the runners of the shared chain, and the `legs` job goes (#49)

**Decision.** The `checks` call keeps `linux-only: false`, so each job runs on the systems the shared chain classifies it for: the unit suite on Linux, Windows and macOS, the other jobs on Linux. The `legs` job is removed. This supersedes the runner part of the entry of 2026-11-12 (#30) and the entry of 2026-11-14 (#32), both copied from the plugin template with their issue numbers.

**Why.** `UAMS-Web/uams-claude-skills#1387` sets one rule for each type of job in every public plugin. Unit tests use file paths and run commands, which differ between systems, and the plugins are developed on Windows and macOS. `legs` proves each release of the shared chain, which `UAMS-Web/wordpress-plugin-template` does for every repository. Until the chain moves the audit of the mutation annotations to Linux, that job runs on three systems as well.

**Rejected.** `all-platform-jobs: pest`, which keeps the audit of the annotations on Linux today, but has to be edited in each plugin that turns on another job the chain runs on three systems. Linux for every job, which `UAMS-Web/wordpress-plugin-template#117` chose and `UAMS-Web/uams-claude-skills#1387` supersedes.

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/49

## 2026-12-26 A weekly run mutates all of `includes/` (#50)

**Decision.** `ci.yml` runs on Mondays at 07:17 UTC as well, and `composer mutate` lifts Composer's 300-second limit on a script.

**Why.** A pull request or a push mutates only the files it changes, so a test weakened without a change under `includes/` can leave a mutant alive that no run reports. A full pass on a developer's machine can take longer than 300 seconds, and Composer would then stop it.

**Rejected.** Mutating everything on every pull request, which repeats the work for files that did not change.

**Companion.** https://github.com/UAMS-Web/uamswp-flowchart/issues/50

## 2026-12-27 The integration suite also runs at the floor, WordPress 6.8 on PHP 8.2 (#48)

**Decision.** `integration` gains a third leg, `Integration (floor)`: WordPress 6.8 on PHP 8.2, single site. It is part of the required `CI` result through the `integration` job. `tests/Integration/composer.json` resolves against PHP 8.2 (`config.platform.php` is `8.2.0`), which moves `doctrine/instantiator` from 2.1.0, which needs PHP 8.4, to 2.0.0. The leg does not install the root Composer setup: the root development tools need PHP 8.4, the plugin has no runtime dependency, and the suite loads only `tests/Integration/vendor`. `wp-phpunit` stays at `~7.0.0` on all three legs. `phpcs.xml.dist` now names 6.8 as the oldest supported WordPress, as the plugin header does. This supersedes the part of the 2026-11-02 entry (#6, a copy of the template's own) that left the integration suite on 7.0 alone.

**Why.** Static analysis against 6.8 stubs and a PHP 8.2 syntax check run no code, so nothing showed that the plugin works on the versions its header declares.

**Rejected.** Checking the floor by static analysis and lint only. The shared chain's own floor legs (`integration: true`), which have no multisite leg. Lowering the root setup to PHP 8.2, which would hold back the unit suite's tools for a job that does not use them.

**Companion.** https://github.com/UAMS-Web/wordpress-plugin-template/issues/116
