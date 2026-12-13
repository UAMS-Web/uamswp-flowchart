The plugin publishes a GitHub release for each version, and the release carries an upload ZIP for a site that installs by hand. The project owner cuts each release; a cloud session cannot push a tag or publish a release.

## Before the tag

1. **Raise the version** in the plugin header (`Version`), and `Stable tag` and the changelog in `readme.txt`. The main file reads `UAMSWP_FLOWCHART_VERSION` from the header with `get_file_data()`, so the header is the one place the number is written. v0.1.0 needs no raise: the header already reads `0.1.0`.
2. **Check the wiki against the release.** Read each page in `docs/wiki/` against the code being released, rewrite any page a change leaves wrong, and set the footer's `Written against` line to the new version. A page needs a change when the release adds, changes or removes a block setting, a field, a message the block shows, or a check.
3. **Merge both to `main`** through a pull request, and wait for its `CI` run on `main` to finish with success.

## Cut it

1. **Draft the notes** from the repository root. For the first release, `-` stands for the start of the history:

   ```bash
   python3 .claude/skills/writing-release-notes/gen_release_notes.py - v0.1.0 \
       --repo UAMS-Web/uamswp-flowchart \
       --lead "One-sentence theme of the release." > notes.md
   ```

   For a later release, name the previous tag in place of `-`. Read `notes.md` and move any bullet the generator put under the wrong heading. On Windows, run it with `py -3`.

2. **Tag and publish** the commit on `main` whose `CI` run succeeded:

   ```bash
   git tag -a v0.1.0 <commit> -m "v0.1.0"
   git push origin v0.1.0
   gh release create v0.1.0 --title 'v0.1.0 — <Theme>' --notes-file notes.md --verify-tag
   ```

   The title uses an em dash with a space on each side.

3. **`release.yml` builds the ZIP.** It runs the download-archive check, builds `uamswp-flowchart-0.1.0.zip` from the tag with the download keep-list, and attaches it to the release.

4. **Publish the wiki.** Run **Publish wiki** from the repository's Actions tab, so the wiki describes the version people install.

To build the ZIP locally, run `composer build`. It lands in `build/`, which is ignored.

**Note:** sites deploy a branch through WP Pusher, so nothing is built at deploy time and no `dist/` directory is committed. Runtime libraries the plugin needs, such as Mermaid in `assets/vendor/`, are committed.

## Reference

- [Adding a runtime folder](Adding-a-runtime-folder.md): the keep-list the ZIP is built from.
- [Troubleshooting](Troubleshooting.md#no-version-header-in-uamswp-flowchartphp): what `composer build` prints when it cannot read the version.
- [Release notes conventions](https://github.com/UAMS-Web/uamswp-flowchart/blob/main/.claude/skills/writing-release-notes/SKILL.md): the title, headings and wording a release uses.
