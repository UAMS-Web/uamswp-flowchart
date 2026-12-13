By the end of this page you will have a Flowchart block on a page: a title, a numbered list of steps that every reader gets, and a chart drawn from the same steps. You type the steps; nothing is drawn by hand.

## Add the block

1. In the block editor, add a block and search for **Flowchart**. The block shows **Start the flowchart**.
2. Choose a starter: **Simple process**, **Yes or no decision** or **Referral path**, or **Start with one empty step**. A starter fills in example steps to replace; it keeps a title you have already typed.
3. Fill in **Flowchart title**. It is the heading above the steps, and screen reader users find the flowchart by it.
4. Add **Introduction (optional)**: one short paragraph, such as who the process is for.

## Write the steps

Each step has:

- **Step title**: what the reader does or decides, up to 80 characters.
- **Details (optional)**: up to 300 characters of plain text, shown under the title in the numbered list but not in the chart.
- **Kind of step**: **A step**, which leads to one other step or ends the flowchart, or **A decision with choices**.
- For a step, **After this step**: **Go on to the step below**, **End here: this is the last step**, or **Go to** another step, chosen by its number and title.
- For a decision, two to four choices, each with a **Label** of up to 40 characters ("Yes", "No") and the step it **Goes to**.

Use **Add a step**, **Add a choice**, and each step's move and remove buttons to build the list. A flowchart holds up to 20 steps. Removing a step that another step leads to asks first, and the steps that led to it then need a new target.

**Note:** the list order is the order the page shows the steps in, numbered. A "Go to" target is how a reader jumps; the order is how they read.

## Fix what the block lists

While a check fails, the block lists the problems, each with a **Go to step** button, and the page cannot be saved; WordPress shows a notice naming the block and the first problem. Common ones, shortened:

- **Add a title.** The flowchart has no title.
- **Step 3 has no title.** Every step needs one.
- **Choice 2 of step 4 does not go to a step.** Pick its target.
- **Step 5 cannot be reached from step 1.** No step or choice leads to it.
- **No path from step 1 ends.** At least one step must be the last step.

## The chart

Once the checks pass, the editor draws the chart about half a second after you stop typing, and it is saved with the page. The **Chart** panel in the sidebar says where it stands:

- **Drawing the chart.**
- **The chart is drawn from the current steps and saved with the page.**
- **The chart could not be drawn.** The page still saves and shows the numbered list without a chart. Change a step to try again, or reload the editor.
- **The chart is too large to save.** Shorten some step titles, or split the process into two flowcharts.

The chart is a picture of the steps. Screen readers, narrow screens and high contrast modes get the numbered list, which always shows.

## Heading, width and background

In the sidebar:

- **Heading level of the title**: match the page outline, one level below the heading the flowchart sits under. On a page with no other headings, use Heading 2.
- **Content width**: **Wide (1020px)** or **Content (630px)**. The background always runs the full width of the page.
- **Background color**: **White**, **Gray** or **Auto**. Auto alternates white and gray with the UAMS blocks next to it.

## Go further

- [Writing good steps](Writing-good-steps.md): how to turn a process into steps people can follow.
- [Accessibility](Accessibility.md): what the block does for readers, and what has been checked.
- [Troubleshooting](Troubleshooting.md): messages the block shows, with their causes and fixes.
