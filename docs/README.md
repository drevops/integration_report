# Integration Report documentation

These pages explain how to check the 3rd-party services your Drupal site calls with Integration Report, from your first integration to scheduled runs. They're for Drupal developers and site maintainers. The [project README](../README.md) covers installation and a short quick start.

Start with [Get started](getting-started.md), then read the page for the task at hand:

| Page | Read it to |
|---|---|
| [Get started](getting-started.md) | See the example checks, add your first integration and run it every hour |
| [How Integration Report works](concepts.md) | Learn the parts of a report, the 2 ways a check runs and how to split a service into checks |
| [Integrations and checks](integrations.md) | Look up every setting of an integration and a check, and change another module's integration |
| [Write steps](steps.md) | Use the shipped steps, check a TLS certificate and write steps of your own |
| [Write a browser check](browser-checks.md) | Test a vendor's JavaScript in a sandboxed frame and call the site from it |
| [Read the report page](report-page.md) | Understand each result on the report page and run checks again |
| [Scheduled runs and notifications](scheduled-runs.md) | Run checks on cron, email the recipients you set and send notifications to another channel |
| [Upgrade from 2.x](upgrade-from-2x.md) | Move a 2.x report class to a 3.x integration |

[integration_report.api.php](../integration_report.api.php) documents the attribute, the methods of an integration, the alter hook and a notifier, with full examples.
