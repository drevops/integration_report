# Scheduled runs and notifications

The report page runs the checks only while someone has it open. A scheduled run runs your server checks on cron, so you hear about an outage without opening the page. Read this page to turn scheduled runs on, choose who gets the emails, see what the schedule runs and send notifications to another channel. It's for site maintainers with the **Administer integration report** permission, and for developers.

## What a scheduled run does

Scheduled runs are off until you set an interval. After that, each cron run checks whether the interval has passed since the last run, and starts a run when it has. Each scheduled run does the following:

- Runs the server steps of every included check whose integration and check have access. Browser checks need a browser, so the run doesn't run them. It also leaves out [live-only checks](concepts.md#choose-when-a-check-runs).
- Holds a lock for up to 15 minutes and renews it before each check, so 2 runs overlap only when 1 check takes longer than that. The run that loses its lock to another run stops and stores none of its results.
- Stores the last result of each check with its time. The stored message holds at most 1,000 characters.
- Compares each new result with the stored one, and sends a notification when a check starts failing or recovers. A slow check counts as passing.

A check that stays failing sends nothing more, so each recipient gets 2 emails about a long outage: 1 when it starts and 1 when it ends. A check that fails on its first run counts as starting to fail.

Each request that a step sends through `$context->http()` stops at the step time limit, so 1 slow request can't stall cron. Each redirect that a step follows gets the full limit again. The limit applies to HTTP requests only. A step's own PHP code and an HTTP client that the integration injects run without it.

## Change the settings

To change the settings, open **Configuration > System > Integration report** at `/admin/config/system/integration-report`. The form needs the **Administer integration report** permission, which Drupal marks as restricted. The report page and its **Scheduled runs** tab link to the form as **Scheduled run settings** for users with that permission.

The form labels each schedule-only check **(schedule only)**. A schedule-only check that you leave out runs only on **Run again**. While **Only the selected integrations and checks** is selected, saving the form keeps the `include` entries that it has no checkbox for. Config that you share between environments then keeps the integrations that this site doesn't have.

![The scheduled run settings form, set to run every hour and email 2 recipients](../.github/assets/screenshot-settings.png)

The `integration_report.settings` config holds the following settings:

| Setting | Field in the form | Default | Description |
|---|---|---|---|
| `interval` | **Run the checks every** | `0` | Seconds between scheduled runs. `0` turns scheduled runs off. Cron must run at least this often. |
| `include` | **Checks to run** | `[]` | The integrations and checks to run. Each entry is an integration plugin ID, or a plugin ID and a check ID joined by `/`: `my_module_api` or `my_module_api/health`. An empty list includes every check. |
| `step_timeout` | **Step time limit** | `10` | Seconds that a request of a step can take in a scheduled run. |
| `recipients` | **Recipients** | `[]` | Email addresses that get the notifications. Each address gets its own email. |
| `digest` | **List every check that is still failing** | `false` | If `true`, each notification also lists every other check that is still failing. If `false`, it lists only the checks that changed. |

To include every check in an hourly run and email 2 people from the command line, keep `include` empty and follow these steps:

1. Set the interval in seconds:

   ```bash
   drush config:set integration_report.settings interval 3600
   ```

2. Set the recipients:

   ```bash
   drush config:set integration_report.settings recipients --input-format=yaml "['ops@example.com', 'dev@example.com']"
   ```

3. Run the checks once:

   ```bash
   drush integration-report:run
   ```

   Confirm that the table lists each check with its status.

The `integration-report:run` command, with the alias `ir:run`, runs the checks on demand, such as from an external scheduler. It runs even when the interval hasn't passed or is `0`, and otherwise does what a scheduled run does. It prints 1 row per included check, with **Not run** for a browser check, and fails while another run holds the lock. For output that a script reads, add a format:

```bash
drush ir:run --format=json
```

## See what the schedule runs

To see which checks the schedule runs and how they went, open the **Scheduled runs** tab of the report page at `/admin/reports/integrations/scheduled-runs`. The tab needs the **Access integration report** permission, as the report page does.

![The Scheduled runs tab with 1 failing and 1 passing check, and a browser check that the schedule doesn't run](../.github/assets/screenshot-scheduled-runs.png)

The summary at the top lists the interval, the time of the last run and when the next run is due. The last run includes runs that `integration-report:run` starts. Cron starts the next run on its first run after that time. While a run holds the lock, the summary says that a run is in progress.

The table has a row for each check that you can see on the report page. A row shows the check's last scheduled result, the time of that result and the message of the step that failed. Each check keeps only its last result, so the tab shows no history. The **Scheduled** column says whether scheduled runs run the check:

| Scheduled | When |
|---|---|
| **Yes** | Scheduled runs run the server steps of the check. |
| **No, runs only on the report page** | The check is [live-only](concepts.md#choose-when-a-check-runs). The row hides a result from before the check became live-only. |
| **No, not selected in the settings** | The `include` setting leaves the check out. The row keeps the result from when the check was included. |
| **No, a browser check needs a browser** | The check is a browser check that the settings include. |

To read the last result of a check in your own code, call `get('my_module_api', 'health')` on the `Drupal\integration_report\Storage\ResultStoreInterface` service. `getAll()` returns the last result of every check. The `Drupal\integration_report\Schedule\ScheduledRunnerInterface` service returns the data of the tab. `getInterval()`, `getLastRun()`, `getNextRun()` and `isRunning()` describe the schedule. `getCheckSchedule()` returns whether scheduled runs run a check, as a `CheckSchedule` case.

## Send notifications to another channel

To send notifications to another channel, such as a chat service, implement `NotifierInterface` and tag the service `integration_report.notifier`. A scheduled run calls every tagged notifier after a run in which a check started failing or recovered. Register the class in the `services.yml` file of your module:

```yaml
services:
  example_module.chat_notifier:
    class: Drupal\example_module\ChatNotifier
    autowire: true
    tags:
      - { name: integration_report.notifier }
```

An exception from `notify()` goes to the site log, and the other notifiers still run. [integration_report.api.php](../integration_report.api.php) has a full notifier that posts 1 line per change to a chat channel.
