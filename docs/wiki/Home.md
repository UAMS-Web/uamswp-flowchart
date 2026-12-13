UAMSWP Flowchart adds the Flowchart block to UAMS WordPress sites. An editor enters a title and an ordered list of steps, and the block shows them as a numbered list every reader gets and a chart drawn from the same steps. Nobody draws anything.

This wiki holds the long-form documentation: guides for editors, the release steps, the reference and troubleshooting. The [README](https://github.com/UAMS-Web/uamswp-flowchart#readme) keeps the overview, the requirements, installation and the development commands.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/uamswp-flowchart#installation): deploy and activate the plugin.
- [Using the block](Using-the-block.md): add a Flowchart block, write its steps, and fix what it lists.

## Guides for editors

- [Writing good steps](Writing-good-steps.md): turn a department's process into steps a reader can follow.
- [Accessibility](Accessibility.md): what the block does for readers, and what has been checked.

## Guides for developers

- [Cutting a release](Cutting-a-release.md): raise the version, check the wiki, draft the notes, publish the release and get the upload ZIP.
- [Adding a runtime folder](Adding-a-runtime-folder.md): put a new folder in the download and keep the keep-list check passing.
- [Making a plugin private](Making-a-plugin-private.md): what the `RUN_REMOTE_CI` switch skips, and running the checks with the local runner.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per message or behavior, with its cause and fix.

## Reference

- [Continuous integration](Continuous-integration.md): the jobs in `ci.yml`, the shared chain it calls, and the `CI` check.

## Project

- [Project](Project.md): where the plugin is developed, the decision log, and how to report a problem.
