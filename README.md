# UAMSWP Flowchart

A WordPress block plugin for UAMS sites. The **Flowchart** block (`uamswp/flowchart`) shows a process (a referral path, an eligibility check, intake steps) without asking the editor to draw anything: the editor enters a title and an ordered list of steps, and the block shows them as a numbered text version and a chart drawn from the same steps.

**Status:** v0.1.0 is prepared. The block, its editor, the text version and the chart work, and the wiki documents them. The release waits on two checks that need a person: the manual accessibility checks ([#17](https://github.com/UAMS-Web/uamswp-flowchart/issues/17)) and a session with a department editor ([#15](https://github.com/UAMS-Web/uamswp-flowchart/issues/15)). The build spec, [`docs/SPEC.md`](docs/SPEC.md), is the reference for what v1 does, and the decision log is [`docs/DECISIONS.md`](docs/DECISIONS.md).

Guides for editors ([Using the block](docs/wiki/Using-the-block.md), [Writing good steps](docs/wiki/Writing-good-steps.md), [Accessibility](docs/wiki/Accessibility.md)), the release steps, the reference and troubleshooting are in the repository's wiki, published from [`docs/wiki/`](docs/wiki/Home.md).

## Requirements

- WordPress 6.8 or newer (tested up to 7.0), single site or multisite.
- PHP 8.2 or newer. On older PHP the plugin shows an admin notice and does not load.

## Installation

1. Deploy the plugin to `wp-content/plugins/uamswp-flowchart/`. UAMS sites deploy a branch of this repository through WP Pusher; a site that installs by hand uploads the release ZIP under **Plugins**, **Add New**, **Upload Plugin**.
2. Activate **UAMSWP Flowchart**. On a multisite network, activate it on each site that needs the block.

Nothing is built at deploy time, and the plugin needs no Composer install on the server. Uninstalling removes its one option; blocks already on pages stay in the post content.

## What is in it

| Path | Purpose |
| --- | --- |
| `uamswp-flowchart.php` | The main file: full plugin header, direct-access guard, PHP floor guard, GPL notice. |
| `includes/` | Namespaced code (`UAMSWeb\Flowchart`) and a small autoloader, so a deployed branch needs no `vendor/`. `Plugin` registers the hooks and the block. |
| `blocks/flowchart/` | `block.json` and the editor script, written against the `wp` globals with no build step. |
| `uninstall.php` | The one place data is removed. Multisite-aware. Activation and deactivation never delete data. |
| `readme.txt` | WordPress.org-format readme. |
| `languages/` | The `.pot` file. |
| `tests/Unit/` | Pest 5 and Brain Monkey: no WordPress, no database. |
| `tests/Integration/` | PHPUnit 9.6 on `wp-phpunit`, with its own `composer.json`. |
| `scripts/` | `build-zip.mjs` (upload ZIP), `check-download-archive.mjs` (keep-list check), `lint-floor.php` (floor lint). |
| `docs/` | The build spec, the decision log and the wiki's pages, published by `.github/workflows/publish-wiki.yml`. |

## Develop

```bash
composer install
composer setup:integration            # the integration suite's own Composer setup
composer test:unit                    # Pest
composer test:integration             # PHPUnit 9.6 against WordPress and a database
composer stan                         # PHPStan
composer test:pint                    # formatting (composer fix:pint to apply)
composer test:phpcs                   # WordPress security sniffs
composer test:refactor                # Rector, dry run
composer check:archive                # the download holds only what the plugin runs
npm ci && npm run spell               # cspell, with cspell.json and project-words.txt
npm run test:js                       # the editor's helper scripts, under Node
npm run test:chart                    # Mermaid draws every fixture, in Chrome
npm run test:a11y                     # axe, reflow and forced colors on the rendered block
FC_URL=… FC_USER=… FC_PASS=… npm run a11y:editor   # the editor checks, against a disposable site
LINT_PHP=/path/to/php8.2 composer lint:floor   # parse shipped files on the floor PHP
```

The unit suite runs on Pest 5, which needs PHP 8.4 for development even though the plugin itself runs on PHP 8.2.

### The integration suite

It boots WordPress through `wp-phpunit` and **drops and rebuilds every table in its test database**.

1. Create a database you can afford to lose: `mysql -u root -e 'CREATE DATABASE uamswp_flowchart_tests'`.
2. Check the plugin out inside a WordPress install (`wp-content/plugins/uamswp-flowchart`), or point `WP_TESTS_ABSPATH` at a core copy: `wp core download --path=/tmp/wordpress --version=7.0.8`.
3. Run `composer test:integration`. Set `WP_MULTISITE=1` to run it as a multisite. `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and `WP_TESTS_DB_HOST` override the defaults. The bootstrap refuses to run against the install's own database.

## Continuous integration

`.github/workflows/ci.yml` calls the shared chain in `UAMS-Web/uams-ci-workflows`. While the repository is private, the chain runs in Actions only when the organization variable `RUN_REMOTE_CI` is `true`; otherwise the checks run locally. [Continuous integration](docs/wiki/Continuous-integration.md) lists the jobs, and [Making a plugin private](docs/wiki/Making-a-plugin-private.md) covers the switch.

## Cut a release

[Cutting a release](docs/wiki/Cutting-a-release.md) covers raising the version, publishing the release, and the upload ZIP that `release.yml` attaches to it. Sites deploy a branch through WP Pusher, so nothing is built at deploy time.

## The download keep-list

`.gitattributes` excludes everything from a branch download and names back only what the plugin runs, and `composer check:archive` and CI fail a change that ships anything else. [Adding a runtime folder](docs/wiki/Adding-a-runtime-folder.md) explains why and how to add a folder to it.

## Credits

Developed and maintained by UAMS Web Services.

Developers:

- Brent Passmore

The header names UAMS Web Services as the `Author`, not individual developers.

## License

GPL-3.0-or-later. Copyright (C) 2026 University of Arkansas for Medical Sciences.
