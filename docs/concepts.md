# How Integration Report works

Read this page to learn the parts that a report is built from, the 2 ways a check runs and how to split a service into checks. It's for developers who write integrations. The other pages use the terms that this page defines.

## Integrations, checks and steps

The report page is built from 3 levels:

| Level | What it is | Example | On the page |
|---|---|---|---|
| Integration | 1 outside system your site depends on, defined by 1 plugin class | Stripe | A heading with the worst result of its checks |
| Check | 1 part of the integration that can break on its own | Payments API | A row under the heading, with a result and the time |
| Step | 1 test inside a check, with 1 result | API answers with HTTP 200 | A line in the expanded row, with its result, time and message |

An integration plugin lists its checks in `define()`, and each check lists its steps. A check runs its steps in order and stops at the first step that fails, so the failed step names what broke. [Integrations and checks](integrations.md) lists what you can set on each level, and [Write steps](steps.md) covers the steps.

## Live and scheduled checks

A check runs in 1 or both of 2 ways:

- **Live checks** run each time someone opens or reloads the report page, so the page shows the current state of each service. The page loads each check in its own `<iframe>`, so a check that redirects, such as single sign-on (SSO), still works. A browser check runs only live, because it needs a browser. Scheduled runs list it as **Not run**.
- **Scheduled checks** run on cron at the interval you set. The site stores each last result and emails the recipients you set when a check starts failing or recovers, so you hear about an outage without opening the page.

By default, every check runs live. It also runs on the schedule after you set an interval, as [Scheduled runs and notifications](scheduled-runs.md) describes. The **Run again** button on the report page runs a check live in every mode.

## Choose when a check runs

To run a check 1 way only, pass 1 of the 3 cases of `Drupal\integration_report\Definition\RunOn` to `runOn()`. `RunOn::Schedule` suits a check that's slow, uses API quota or is rate-limited. `RunOn::Page` makes a check live-only.

| Case | Live, on page load | Scheduled runs |
|---|---|---|
| `RunOn::Both` | Runs the check | Run the check |
| `RunOn::Page` | Runs the check | Leave the check out, and the settings form doesn't offer it |
| `RunOn::Schedule` | Shows the last scheduled result, or **Not run yet** when there is none | Run the check |

**Run again** runs a check on the page in every mode. To check a certificate only on the schedule:

```php
$integration->check('certificate', $this->t('API certificate'))
  ->runOn(RunOn::Schedule)
  ->step(new CertificateExpiryStep('expiry', $this->t('Certificate is valid for 30 days or more'), host: 'api.example.com', days: 30));
```

A schedule-only check gets new results only while [scheduled runs](scheduled-runs.md) are on and their settings include it. A browser check needs a browser, so a browser check set to `RunOn::Schedule` throws a `LogicException` when its integration's checks are built. The report page then shows that integration as **FAIL**.

## Group your checks

- **1 integration per outside system** you depend on, such as Stripe, Salesforce or your single sign-on provider.
- **1 check per thing that breaks on its own.** If a failure needs a different fix or a different person, it's a separate check, such as "Payments API" and "Webhooks".
- **Steps follow a real request:** reach the service, sign in, do a real operation, then check the answer. Make each step test 1 thing, so the failed step names what broke.

A failed step skips the steps after it in the same check. Give a step that fails for an unrelated reason, such as a certificate that's about to expire, a check of its own, so the other steps still run.

## What's next

- [Get started](getting-started.md) - Add your first integration.
- [Write steps](steps.md) - Use the shipped steps or write your own.
- [Write a browser check](browser-checks.md) - Test a vendor's JavaScript in the browser.
