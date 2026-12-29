# Read the report page

The report page at **Reports > Integration report** (`/admin/reports/integrations`) shows the result of every check. Read this page to understand each color and status, expand a check to its steps and run checks again. It's for anyone with the **Access integration report** permission.

## Integrations and their checks

The page lists each integration as a collapsed heading with its checks under it:

![The report page with each integration collapsed to its heading and result](../.github/assets/screenshot-collapsed.png)

Each check row starts amber with **Loading...**. The steps run in order, and the row changes after they finish:

| Steps | Row | Result |
|---|---|---|
| Every step passes in less than the slow time | Green | **OK** and the time |
| Every step passes, but they take the slow time or longer | Amber | **SLOW** and the time |
| A step fails | Red, expanded to its steps | **FAIL** and the time |

The slow time is 10 seconds unless the check sets another with `slowAfter()`, as [Integrations and checks](integrations.md#check-settings) describes.

After a step fails, the remaining steps of the check don't run, and the row lists them as **Skipped**. Each step shows its result, its time and its message:

![A failing check expanded to its failed step and the skipped step after it](../.github/assets/screenshot-failed.png)

A [schedule-only check](concepts.md#choose-when-a-check-runs) doesn't run on page load. Its row starts with its last scheduled result, in the colors of the table. Without one, the row shows **Not run yet**, with no color.

The integration heading shows the worst result of its checks. It shows **FAIL** when any check fails, even while its other checks run. Until then, it shows **Loading...** while any check runs. **Not run yet** ranks between **OK** and **SLOW**. A failing check also expands its integration.

The heading shows **No checks** when the integration has no check to show, such as when every check is turned off in this environment. When the site can't load the checks of an integration, the heading shows **FAIL** and the site log has the details.

## Expand and run checks

To show or hide what's under a heading or a row, click it or focus it and press <kbd>Enter</kbd> or <kbd>Space</kbd>. Each heading and row reports its state to screen readers through `aria-expanded`.

To run a check again without reloading the page, click its **Run again** button. The **Run again** button of an integration runs all its checks. Each button stays disabled while its checks run.

A check that a [scheduled run](scheduled-runs.md) ran also shows its last result when you expand it, such as **Last scheduled run: FAIL, 15 minutes ago. Token check: The site rejected the token.** A live-only check hides this line.
