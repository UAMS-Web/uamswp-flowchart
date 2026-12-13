=== UAMSWP Flowchart ===
Contributors: uams
Tags: block, flowchart, accessibility
Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A flowchart block: a process entered as steps and shown as numbered text and a chart drawn from the same steps.

== Description ==

Adds the Flowchart block (`uamswp/flowchart`). An editor enters a title and an ordered list of steps, and never draws anything. The block shows the steps as a numbered list that screen readers, zoom and search engines read in full, and a chart drawn from the same steps beside it.

The editor needs no diagramming: steps are added, moved and removed with buttons, each step leads to the step below, ends the flowchart, or goes to a step chosen by number and title, and a decision step carries two to four choices. Three starter templates (Simple process, Yes or no decision, Referral path) give a place to begin. The block checks the steps before the page can be saved, and names each problem and the step it is in.

The chart is drawn in the editor and saved with the page, so the page needs no JavaScript. It is hidden from screen readers, on narrow blocks and under forced colors, where the numbered list carries every step.

The guides for editors, Using the block and Writing good steps, are in the plugin's GitHub wiki.

== Installation ==

1. Deploy the plugin folder to `/wp-content/plugins/`, or upload the release ZIP on the Plugins screen.
2. Activate the plugin on the Plugins screen. On a multisite network, activate it on the sites that use it.

== Changelog ==

= 0.1.0 =
* First release: the Flowchart block, its step editor with three starter templates and save checks, the numbered text version, and a chart drawn in the editor and stored with the page.
