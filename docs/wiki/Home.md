UAMSWP Flowchart adds the Flowchart block to UAMS WordPress sites. An editor enters a title and an ordered list of steps, and the block shows them as a numbered text version and a chart drawn from the same steps. The plugin is being built: this version registers an empty block, and the [build spec](https://github.com/UAMS-Web/uamswp-flowchart/blob/main/docs/SPEC.md) sets out what follows.

This wiki holds the long-form documentation: the task guides, the reference and troubleshooting. The [README](https://github.com/UAMS-Web/uamswp-flowchart#readme) keeps the overview, the requirements, installation and the development commands. Guides for editors are added as the block gains its editor.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/uamswp-flowchart#installation): deploy and activate the plugin.

## Guides

- [Adding a runtime folder](Adding-a-runtime-folder.md): put a new folder in the download and keep the keep-list check passing.
- [Cutting a release](Cutting-a-release.md): raise the version, publish a release, and get the upload ZIP.
- [Making a plugin private](Making-a-plugin-private.md): what the `RUN_REMOTE_CI` switch skips, and running the checks with the local runner.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per message or behavior, with its cause and fix.

## Reference

- [Continuous integration](Continuous-integration.md): the jobs in `ci.yml`, the shared chain it calls, and the `CI` check.

## Project

- [Project](Project.md): where the plugin is developed, the decision log, and how to report a problem.
