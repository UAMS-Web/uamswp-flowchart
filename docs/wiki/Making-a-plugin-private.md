Written against v1.1.2.

A plugin made from the template is public by default, where GitHub Actions minutes are free. A plugin that must be private keeps `.github/workflows/ci.yml`, which reads the organization variable `RUN_REMOTE_CI`: unless the value is `true`, a private repository starts no runner for the chain, and the same checks run on a developer's machine instead, because private repositories pay for Actions minutes.

**In a plugin made from this template:** a public plugin can delete this page with every link to it: `grep -rn Making-a-plugin-private docs/wiki README.md` lists them. A private plugin keeps it as the record of the switch.

## Steps

1. Make the repository private.
2. Keep `.github/workflows/ci.yml`. With `RUN_REMOTE_CI` off, the `checks`, `legs`, `integration` and `spell` jobs are skipped, and `CI` reports success after printing that no chain ran.
3. Run the same checks with the shared local CI runner: the `local-ci` skill and its `local-ci.json` template, which the shared sync delivers once the plugin is onboarded.
4. Do not require `CI` in a ruleset while the variable is off, and remove the requirement if a ruleset already has it. Its success then proves nothing about the code.
5. Keep `.github/workflows/release.yml`. It runs only when a release is published.

With `RUN_REMOTE_CI` set to `true`, a private repository runs the chain as a public one does, and `CI` fails unless every needed job succeeds.

## Reference

- [Continuous integration](Continuous-integration.md): the jobs `ci.yml` runs, which the local runner stands in for while the switch is off.
- [Cutting a release](Cutting-a-release.md): what `release.yml` does.
