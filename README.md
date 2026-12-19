<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Integration Report logo"></a>
</div>

<h1 align="center">Integration Report</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/integration_report.svg)](https://github.com/drevops/integration_report/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/integration_report.svg)](https://github.com/drevops/integration_report/pulls)
[![Build, test and deploy](https://github.com/drevops/integration_report/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/integration_report/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/integration_report/graph/badge.svg)](https://codecov.io/gh/drevops/integration_report)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/integration_report)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

</div>

---

![The report page with every check passing and 2 checks expanded to their steps](.github/assets/screenshot.png)

**Integration Report** checks the 3rd-party services your Drupal site calls and shows every result on 1 page. It's for developers and site maintainers whose sites depend on outside APIs. You write an integration plugin for each service, and define its checks and their steps. The page shows each check's result, time and step results. You can also write an integration for a module that has no status page of its own.

- [Features](#features)
- [Installation](#installation)
- [Post-installation](#post-installation)
- [Usage](#usage)
  - [Live and scheduled checks](#live-and-scheduled-checks)
  - [Add an integration](#add-an-integration)
  - [Write steps](#write-steps)
  - [Write a browser check](#write-a-browser-check)
  - [Results](#results)
  - [Scheduled runs and notifications](#scheduled-runs-and-notifications)
  - [Upgrade from 2.x](#upgrade-from-2x)
- [Community documentation](#community-documentation)
- [Contributing](#contributing)
- [Security](#security)

## Features

- **All checks on 1 page** - **Reports > Integration report**, at `/admin/reports/integrations`, groups the checks under their integrations and runs a check again on request.
- **Plugin per integration** - An integration is 1 plugin class with an `#[Integration]` attribute, and it needs no service definition.
- **Typed checks and steps** - An integration defines its checks with a typed builder, and each check runs its steps in order.
- **Ready-made steps** - Shipped step classes check an HTTP status or the text of a response, and a custom step is 1 PHP method.
- **Isolated checks** - Each check runs in its own `<iframe>`, which suits checks that redirect, such as single sign-on (SSO).
- **Browser checks** - A browser check runs a script in a sandboxed `<iframe>`, such as a vendor's JavaScript. The script can ask the site to run named server calls.
- **Scheduled runs and alerts** - Cron runs the server steps of your checks and emails you when a check starts failing or recovers. A settings form sets the schedule and the recipients, and a **Scheduled runs** tab lists what the schedule runs with each last result.
- **Per-environment checks** - An integration or a single check can stay off the page, such as in production.
- **Alter hook** - Another module can hide or reorder integrations with `hook_integration_report_info_alter()`.

## Installation

The module requires Drupal 11.5 or newer, or Drupal 12, and PHP 8.3 or newer. Install it with Composer and enable it with Drush:

```bash
composer require drupal/integration_report
drush pm:install integration_report
```

## Post-installation

1. Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.
2. Add an integration for each service you want to check, as [Add an integration](#add-an-integration) describes.
3. Open **Reports > Integration report** at `/admin/reports/integrations`.

To run the checks on a schedule, grant the **Administer integration report** permission to the roles that set it up, and follow [Scheduled runs and notifications](#scheduled-runs-and-notifications).

## Usage

The report page is built from 3 levels:

| Level | What it is | Example | On the page |
|---|---|---|---|
| Integration | 1 outside system your site depends on, defined by 1 plugin class | Stripe | A heading with the worst result of its checks |
| Check | 1 part of the integration that can break on its own | Payments API | A row under the heading, with a result and the time |
| Step | 1 test inside a check, with 1 result | API answers with HTTP 200 | A line in the expanded row, with its result, time and message |

### Live and scheduled checks

A check runs in 1 or both of 2 ways:

- **Live checks** run each time someone opens or reloads the report page, so the page shows the current state of each service. A browser check runs only live, because it needs a browser. Scheduled runs list it as **Not run**.
- **Scheduled checks** run on cron at the interval you set. The site stores each last result and emails the recipients you set when a check starts failing or recovers, so you hear about an outage without opening the page.

By default, every check runs live. It also runs on the schedule after you set an interval, as [Scheduled runs and notifications](#scheduled-runs-and-notifications) describes. To run a check 1 way only, call `runOn()`, as [Choose when a check runs](#choose-when-a-check-runs) describes. `RunOn::Schedule` suits a check that's slow, uses API quota or is rate-limited. `RunOn::Page` makes a check live-only.

### Add an integration

To add an integration that checks an API from your module `my_module`:

1. Create `src/Plugin/Integration/MyApiIntegration.php` in `my_module` with the following content:

   ```php
   <?php

   declare(strict_types=1);

   namespace Drupal\my_module\Plugin\Integration;

   use Drupal\Core\StringTranslation\TranslatableMarkup;
   use Drupal\integration_report\Attribute\Integration;
   use Drupal\integration_report\Builder\IntegrationBuilder;
   use Drupal\integration_report\IntegrationBase;
   use Drupal\integration_report\Step\HttpStatusStep;
   use Drupal\integration_report\Step\ResponseContainsStep;

   #[Integration(
     id: 'my_module_api',
     label: new TranslatableMarkup('My API'),
     description: new TranslatableMarkup('The API that My Module sends orders to.'),
   )]
   class MyApiIntegration extends IntegrationBase {

     public function define(IntegrationBuilder $integration): void {
       $integration->check('health', $this->t('Health endpoint'))
         ->step(new HttpStatusStep('reachable', $this->t('API answers'), 'https://api.example.com/health'))
         ->step(new ResponseContainsStep('healthy', $this->t('API reports itself healthy'), 'https://api.example.com/health', '"status":"ok"'));
     }

   }
   ```

   Replace the URLs with the ones of your API. The attribute names the integration, and `define()` adds its checks and their steps.

2. Rebuild the caches, so Drupal discovers the new plugin:

   ```bash
   drush cache:rebuild
   ```

3. Open `/admin/reports/integrations`. Confirm that the **My API** heading shows **OK**. Click the heading, then click the **Health endpoint** row to see the result of each step.

To add content below the checks of an integration, return a render array from `build()`. [How the page handles report output](#how-the-page-handles-report-output) covers what the page escapes.

### Write steps

A step is an object that implements `StepInterface`. Its `run()` method returns a `StepResult`, created with `StepResult::pass()`, `StepResult::fail()` or `StepResult::skipped()`, each with an optional message.

The module ships 3 step classes:

| Class | Passes when |
|---|---|
| `HttpStatusStep` | The URL answers with the expected status code, `200` by default. It also takes the HTTP method |
| `ResponseContainsStep` | The URL answers with a body that contains the given text |
| `CertificateExpiryStep` | The host's TLS certificate is trusted, matches the host name and expires in the given number of days or later, `14` by default. It also takes the port, `443` by default |

The 2 HTTP steps fail with a message when the site can't connect to the URL.

`CertificateExpiryStep` fails in 4 cases:

- The certificate expires within the given days.
- The certificate has already expired, even an untrusted one.
- The certificate doesn't chain to a trusted root or doesn't match the host name.
- The site can't connect or read the certificate.

Its messages name only the host and port.

For a step of your own, pass a method to `CallbackStep`. The method receives a `StepContext`, which holds the site's HTTP client and the results of the earlier steps of the check. A step passes a value on with `StepResult::pass($message, $value)`, and a later step reads it with `$context->value('step_id')`:

```php
$integration->check('orders', $this->t('Orders'))
  ->step(new HttpStatusStep('list', $this->t('Order list answers'), 'https://api.example.com/orders'))
  ->step(new CallbackStep('count', $this->t('Order list is not empty'), $this->checkOrderCount(...)));
```

```php
protected function checkOrderCount(StepContext $context): StepResult {
  $orders = json_decode((string) $context->value('list')->getBody(), TRUE);

  return $orders === [] ? StepResult::fail($this->t('The order list is empty.')) : StepResult::pass($this->t('@count orders.', ['@count' => count($orders)]));
}
```

`HttpStatusStep` passes on the response as its value, so the `count` step reads the response of the `list` step.

For a step that several integrations reuse, extend `StepBase`. For a reusable step that checks 1 response, extend `HttpStepBase` and implement `evaluate()`.

When a step throws an exception, the page logs it and shows the step as failed with a generic message. Exception text can hold credentials, so it stays in the log.

#### Add a certificate check

<details>
<summary>Show the arguments of <code>CertificateExpiryStep</code>, an example and its time limits</summary>

`CertificateExpiryStep` runs only in the checks you add it to. In your integration's `define()`, pass it to `step()` as you would any other step. Its constructor takes the following arguments:

| Argument | Default | Description |
|---|---|---|
| `id` | Required | The step ID, unique within its check |
| `label` | Required | The step label on the report page |
| `host` | Required | The host whose certificate the step reads |
| `port` | `443` | The port of the TLS service |
| `days` | `14` | The step fails when the certificate expires within this many days. `0` fails only an expired certificate |
| `reader` | A `StreamCertificateReader` | Reads the certificate. See [Read the certificate another way](#read-the-certificate-another-way) |
| `time` | The system time | A `TimeInterface` that gives the current time, for tests |

Name the optional arguments you set, so you can skip the ones that keep their default. To fail a check when the payments API's certificate has fewer than 30 days left:

```php
$integration->check('certificate', $this->t('API certificate'))
  ->step(new CertificateExpiryStep('expiry', $this->t('Certificate is valid for 30 days or more'), host: 'api.example.com', days: 30));
```

A failed step skips the steps after it in the same check. Give the certificate step a check of its own, as in this example, so the HTTP steps of your API check still run when the certificate is about to expire.

`CertificateExpiryStep` runs wherever its check runs: on the report page, and in scheduled runs when the settings include its check. To keep its TLS connections off page loads, run its check [only on the schedule](#choose-when-a-check-runs). When its check starts failing in a scheduled run, the run sends a notification as it does for any other check. A passing result carries the expiry timestamp as its value, so a later step in the same check reads it with `$context->value('expiry')`.

The step opens its own TLS connection, so the step time limit of scheduled runs doesn't apply to it. Each connection can take up to 10 seconds. When the verified connection fails, `CertificateExpiryStep` connects a second time without verification to read the date of an expired certificate.

</details>

#### Read the certificate another way

<details>
<summary>Show how to pass your own certificate reader or a shorter time limit</summary>

To read the certificate through a proxy or with a different time limit, pass your own reader as `reader`. A reader implements `CertificateReaderInterface`. Its `read($host, $port)` method returns a `Certificate` with the expiry timestamp and whether the certificate is trusted, or throws `CertificateReadException`. For a shorter time limit alone, pass the shipped reader with the seconds that each connection can take:

```php
new CertificateExpiryStep('expiry', $this->t('Certificate is valid'), host: 'api.example.com', reader: new StreamCertificateReader(5.0));
```

An integration plugin autowires its constructor, so it can take a reader service of your own and pass it to each step it adds.

</details>

### Integration settings

The `#[Integration]` attribute takes 6 properties:

<details>
<summary>Show the attribute's properties, such as <code>id</code>, <code>weight</code> and <code>https</code></summary>

| Property | Default | Description |
|---|---|---|
| `id` | Required | The plugin ID, which appears in the check URLs. Prefix it with your module name to keep it unique. |
| `label` | Required | The name of the integration on the page. |
| `description` | Empty | The text under the name. |
| `weight` | `0` | The order on the page. Lower weights come first, and integrations with the same weight sort by label. |
| `https` | `NULL` | If `TRUE`, the check `<iframe>` URLs use HTTPS. If `FALSE`, they use HTTP. If `NULL`, they use the protocol of the report page. |
| `deriver` | None | A deriver class that makes several integrations from 1 class, such as 1 integration per configured endpoint. |

</details>

An integration implements `define()` and can also override the following methods:

| Method | Default | Description |
|---|---|---|
| `access()` | `TRUE` | If `FALSE`, the page leaves the integration out and its check URLs return 403. |
| `build()` | Empty | A render array that the page shows below the checks of the integration. |

`IntegrationBase` autowires each constructor argument after the first 3 by its type, so an integration that needs a service adds it to its constructor and needs no `create()` method.

To change the integration of another module, implement `hook_integration_report_info_alter()`, as [integration_report.api.php](integration_report.api.php) shows.

### Check settings

`$integration->check($id, $label)` returns a builder with the following methods:

| Method | Default | Description |
|---|---|---|
| `step($step)` | None | Adds a server step. Steps run in the order you add them. |
| `browser($script)` | None | Makes the check a browser check, as [Write a browser check](#write-a-browser-check) describes. |
| `description($text)` | Empty | The text under the check's label. |
| `slowAfter($milliseconds)` | `10000` | The time from which a passing check shows as slow. |
| `access($access)` | `TRUE` | If `FALSE`, the page leaves the check out and its URLs return 403. |
| `runOn($runOn)` | `RunOn::Both` | When the check runs, as [Choose when a check runs](#choose-when-a-check-runs) describes. |

A check has server steps or a browser script, never both. Check and step IDs and server call names use lowercase letters, digits and underscores. A check ID is unique within its integration, and a step ID or a server call name within its check.

### Choose when a check runs

Pass 1 of the 3 cases of `Drupal\integration_report\Definition\RunOn` to `runOn()`:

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

A schedule-only check gets new results only while [scheduled runs](#scheduled-runs-and-notifications) are on and their settings include it. A browser check needs a browser, so a browser check set to `RunOn::Schedule` throws a `LogicException` when its integration's checks are built. The report page then shows that integration as **FAIL**.

### Write a browser check

A browser check tests something that only works in a browser, such as a vendor's JavaScript SDK or a checkout widget. Its script runs in a sandboxed `<iframe>` on the report page, where it can't read the page or your site's responses as the person viewing the report.

To add a browser check, call `browser()` with the URL of your script instead of adding steps:

```php
$integration->check('checkout', $this->t('Checkout in the browser'))
  ->browser(Url::fromUri('base:' . $this->moduleList->getPath('my_module') . '/js/checkout-check.js')->toString())
  ->data(new CheckoutData($this->config->get('public_key')))
  ->serverCall('verify', $this->verifyToken(...));
```

The script reports its steps through the `IntegrationReport` object:

```js
(async ({ IntegrationReport }) => {
  const token = await IntegrationReport.step('token', 'Test token created', () =>
    Vendor.createToken(IntegrationReport.data.publicKey),
  );

  await IntegrationReport.step('verify', 'Site verifies the token', async () => {
    const answer = await IntegrationReport.serverCall('verify', { token });
    if (!answer.valid) {
      throw new Error('The site rejected the token.');
    }
  });

  IntegrationReport.done();
})(window);
```

`IntegrationReport` has 4 members:

<details>
<summary>Show what <code>data</code>, <code>step()</code>, <code>serverCall()</code> and <code>done()</code> do</summary>

| Member | Description |
|---|---|
| `data` | The values from `data()`, as a plain object. |
| `step(id, label, callback)` | Runs the callback and reports a step. The step passes when the callback returns or resolves, and fails with the error message when it throws or rejects. After a failure, later steps report **Skipped** without running. Returns the callback's value. |
| `serverCall(name, payload)` | Asks the site to run a server call of the check, and resolves with its answer. Rejects with the error when the call fails. |
| `done()` | Reports that the check has finished. Call it after the last step. |

</details>

A check that doesn't call `done()` within 30 seconds fails, and so does a script that throws an error outside a step or fails to load. Step messages show as plain text.

The check's PHP sets up the script with 4 builder methods:

<details>
<summary>Show <code>browser()</code>, <code>page()</code>, <code>data()</code> and <code>serverCall()</code></summary>

| Method | Description |
|---|---|
| `browser($script)` | The URL of the script: an `http` or `https` URL, or a path that starts with `/`. A check with a script has no server steps. |
| `page($page)` | What the frame loads before the script, rendered for an anonymous visitor. `BrowserPage::Minimal`, the default, loads Drupal core's JavaScript and the anonymous `drupalSettings`. `BrowserPage::Anonymous` loads the full frontend page that an anonymous visitor gets, with the theme, blocks and site-wide scripts. |
| `data($data)` | A `JsonSerializable` object whose JSON becomes `IntegrationReport.data`. Put only values the script may see, such as a public key. |
| `serverCall($name, $handler)` | A server call the script can make. The handler takes a `ServerCallRequest` and returns a `ServerCallResponse`. |

</details>

A server call handler runs as normal PHP code in a request of the person viewing the report, so it can use secrets, such as a vendor's secret key:

```php
protected function verifyToken(ServerCallRequest $request): ServerCallResponse {
  $token = $request->getString('token');

  return ServerCallResponse::create(['valid' => $token !== NULL && $this->vendorClient->verify($token)]);
}
```

`ServerCallRequest` reads payload values with `getString()`, `getInt()`, `getBool()` and `has()`. For nested values, use `payload()`. The payload comes from the script, so validate each value. Everything in the `ServerCallResponse` reaches the script, so return results such as `valid`, never secrets. An exception in a handler goes to the site log, and the script gets a generic error.

The report page forwards only the server call names that the check lists. To take any name, implement `ServerCallHandlerInterface` on the integration: its `handleServerCall($check_id, $request)` method then receives every server call that no check lists. [Browser checks](#browser-checks) covers what the script can and can't reach.

### Results

The page lists each integration as a collapsed heading with its checks under it:

![The report page with each integration collapsed to its heading and result](.github/assets/screenshot-collapsed.png)

Each check row starts amber with **Loading...**. The steps run in order, and the row changes after they finish:

| Steps | Row | Result |
|---|---|---|
| Every step passes in less than the slow time | Green | **OK** and the time |
| Every step passes, but they take the slow time or longer | Amber | **SLOW** and the time |
| A step fails | Red, expanded to its steps | **FAIL** and the time |

After a step fails, the remaining steps of the check don't run, and the row lists them as **Skipped**. Each step shows its result, its time and its message:

![A failing check expanded to its failed step and the skipped step after it](.github/assets/screenshot-failed.png)

A [schedule-only check](#choose-when-a-check-runs) doesn't run on page load. Its row starts with its last scheduled result, in the colors of the table. Without one, the row shows **Not run yet**, with no color.

The integration heading shows the worst result of its checks. It shows **FAIL** when any check fails, even while its other checks run. Until then, it shows **Loading...** while any check runs. **Not run yet** ranks between **OK** and **SLOW**. A failing check also expands its integration.

To show or hide what's under a heading or a row, click it or focus it and press <kbd>Enter</kbd> or <kbd>Space</kbd>. Each heading and row reports its state to screen readers through `aria-expanded`.

To run a check again without reloading the page, click its **Run again** button. The **Run again** button of an integration runs all its checks. Each button stays disabled while its checks run.

A check that a [scheduled run](#scheduled-runs-and-notifications) ran also shows its last result when you expand it, such as **Last scheduled run: FAIL, 15 minutes ago. Token check: The site rejected the token.** A live-only check hides this line.

### Scheduled runs and notifications

The report page runs the checks only while someone has it open. A scheduled run checks them on cron, so you hear about an outage without opening the page. Each scheduled run does the following:

- Runs the server steps of every included check whose integration and check have access. Browser checks need a browser, so the run lists them as **Not run**. The run leaves out [live-only checks](#choose-when-a-check-runs).
- Holds a lock, so 2 runs can't overlap.
- Stores the last result of each check with its time.
- Compares each new result with the stored one, and sends a notification when a check starts failing or recovers. A slow check counts as passing.

A check that stays failing sends nothing more, so a long outage sends 2 emails: 1 when it starts and 1 when it ends. A check that fails on its first run counts as starting to fail.

Each request that a step sends through `$context->http()` stops at the step time limit, so a slow service can't stall cron. The limit applies to HTTP requests only. A step's own PHP code and an HTTP client that the integration injects run without it.

To change the settings, open **Configuration > System > Integration report** at `/admin/config/system/integration-report`. The form needs the **Administer integration report** permission, which Drupal marks as restricted. The report page links to the form as **Scheduled run settings** for users with that permission. When you save, the form keeps the `include` entries of integrations that this site doesn't have, so config that you share between environments keeps them. The form labels each schedule-only check **(schedule only)**. Leaving one out stops it running except on **Run again**.

![The scheduled run settings form, set to run every hour and email 2 recipients](.github/assets/screenshot-settings.png)

The `integration_report.settings` config holds 5 settings:

<details>
<summary>Show <code>interval</code>, <code>include</code>, <code>step_timeout</code>, <code>recipients</code> and <code>digest</code></summary>

| Setting | Default | Description |
|---|---|---|
| `interval` | `0` | Seconds between scheduled runs. `0` turns scheduled runs off. Cron must run at least this often. |
| `include` | `[]` | The integrations and checks to run. Each entry is an integration plugin ID, or a plugin ID and a check ID joined by `/`: `my_module_api` or `my_module_api/health`. An empty list runs every check. |
| `step_timeout` | `10` | Seconds that a request of a step can take in a scheduled run. |
| `recipients` | `[]` | Email addresses that get the notifications. Each address gets its own email. |
| `digest` | `false` | If `true`, each notification also lists every other check that is still failing. If `false`, it lists only the checks that changed. |

</details>

To run every check each hour and email 2 people from the command line:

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

The `integration-report:run` command, with the alias `ir:run`, runs the checks on demand, such as from an external scheduler. It skips the interval and otherwise does what a scheduled run does. It prints 1 row per check, and fails while another run holds the lock. For output that a script reads, add a format:

```bash
drush ir:run --format=json
```

#### See what the schedule runs

To see which checks the schedule runs and how they went, open the **Scheduled runs** tab of the report page at `/admin/reports/integrations/scheduled-runs`. The tab needs the **Access integration report** permission, as the report page does.

<details>
<summary>Show each check's last scheduled result, whether the schedule runs it, and the services behind the tab</summary>

![The Scheduled runs tab with 1 failing and 1 passing check, and a browser check that the schedule doesn't run](.github/assets/screenshot-scheduled-runs.png)

The summary at the top lists the interval, the time of the last run and when the next run is due. The last run includes runs that `integration-report:run` starts. Cron starts the next run on its first run after that time. While a run holds the lock, the summary says that a run is in progress.

The table has a row for each check that you can see on the report page. A row shows the check's last scheduled result, the time of that result and the message of the step that failed. Each check keeps only its last result, so the tab shows no history. The **Scheduled** column says whether scheduled runs run the check:

| Scheduled | When |
|---|---|
| **Yes** | Scheduled runs run the server steps of the check. |
| **No, runs only on the report page** | The check is [live-only](#choose-when-a-check-runs). The row hides a result from before the check became live-only. |
| **No, not selected in the settings** | The `include` setting leaves the check out. The row keeps the result from when the check was included. |
| **No, a browser check needs a browser** | The check is a browser check. |

To read the last result of a check in your own code, call `get('my_module_api', 'health')` on the `Drupal\integration_report\Storage\ResultStoreInterface` service. `getAll()` returns the last result of every check. The `Drupal\integration_report\Schedule\ScheduledRunnerInterface` service returns the data of the tab. `getInterval()`, `getLastRun()`, `getNextRun()` and `isRunning()` describe the schedule. `getCheckSchedule()` returns whether scheduled runs run a check, as a `CheckSchedule` case.

</details>

To send notifications to another channel, such as a chat service, implement `NotifierInterface` and tag the service `integration_report.notifier`. [integration_report.api.php](integration_report.api.php) has an example.

### Group your checks

- **1 integration per outside system** you depend on, such as Stripe, Salesforce or your single sign-on provider.
- **1 check per thing that breaks on its own.** If a failure needs a different fix or a different person, it's a separate check, such as "Payments API" and "Webhooks".
- **Steps follow a real request:** reach the service, sign in, do a real operation, then check the answer. Make each step test 1 thing, so the failed step names what broke.

### Upgrade from 2.x

In 3.x, an integration is a plugin instead of a tagged service, and it defines checks and steps instead of a `callback()` method. 3.x requires Drupal 11.5 or newer, which autowires plugin constructors. To move a 2.x report:

<details>
<summary>Show the 10 upgrade steps and a 2.x report before and after the move</summary>

1. Move the class into `src/Plugin/Integration/`, change its namespace to `Drupal\my_module\Plugin\Integration`, and extend `IntegrationBase`.
2. Replace `info()` with an `#[Integration]` attribute. Add an `id`, rename `name` to `label` and `secure_callback` to `https`, and remove `use_callback`.
3. Replace `callback()` with `define()`. Turn each test that `callback()` ran into a step of a check, as [Write steps](#write-steps) shows. A message that `callback()` returned becomes the message of a step result.
4. Change the constructor to take `array $configuration, string $plugin_id, mixed $plugin_definition` and then your own services. Pass the first 3 arguments to `parent::__construct()`, and remove the `TranslationInterface` and `RendererInterface` arguments.
5. Delete the report's entry from the `services.yml` file of your module.
6. Move the `priority` of the service tag to the `weight` of the attribute, with its sign flipped. In 2.x a higher priority came first, and in 3.x a lower weight comes first.
7. Replace the `js` URL with a browser check, as [Write a browser check](#write-a-browser-check) shows. The script reports its steps with `IntegrationReport.step()` and finishes with `IntegrationReport.done()`.
8. Replace `statusPage()` with `build()`, which returns `['#markup' => $markup]` or another render array.
9. Replace the `access` key of `info()` with an `access()` method.
10. Update any code that builds a check URL or reads the page markup. The URL is `/admin/reports/integrations/{integration}/{check}`, and the `data-status-result` and `data-debug-result` attributes hold `{integration}/{check}`.

A 2.x report before the move:

```php
class MyApiReport extends IntegrationReportBase {

  public function __construct(TranslationInterface $translation, RendererInterface $renderer, protected ClientInterface $httpClient) {
    parent::__construct($translation, $renderer);
  }

  public function info(): array {
    return ['name' => $this->t('My API')];
  }

  public function callback(): array {
    $response = $this->httpClient->request('GET', 'https://api.example.com/health', ['http_errors' => FALSE]);

    return ['success' => $response->getStatusCode() === 200];
  }

}
```

The same integration in 3.x:

```php
#[Integration(
  id: 'my_module_api',
  label: new TranslatableMarkup('My API'),
)]
class MyApiIntegration extends IntegrationBase {

  public function define(IntegrationBuilder $integration): void {
    $integration->check('health', $this->t('Health endpoint'))
      ->step(new HttpStatusStep('reachable', $this->t('API answers'), 'https://api.example.com/health'));
  }

}
```

</details>

## Additional requirements

None.

## Recommended modules

None.

## Similar projects

None.

## Supporting this project

- [GitHub Sponsors for DrevOps](https://github.com/sponsors/drevops) - Funds DrevOps, the maintainers of Integration Report.

## Community documentation

- [integration_report.api.php](integration_report.api.php) - Documents the attribute, the methods that an integration implements and the alter hook.
- [Integration Report Example module](modules/integration_report_example) - Holds 2 working integrations. Run `drush pm:install integration_report_example` to add them to the page.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

The report page and its check URLs require the **Access integration report** permission. The page lists your site's integrations and runs their checks on each visit, so grant the permission only to trusted roles. The settings form requires the **Administer integration report** permission. The form sets who gets the notification emails, so grant this permission only to trusted roles too.

### How the page handles report output

A step's message can hold text from the service it checks, such as an error from an API response. The page treats each part of an integration's output as follows:

<details>
<summary>Show how the page treats step messages, exceptions, <code>build()</code> output, browser scripts and notification emails</summary>

- **Step messages**: the check page renders the step results as an item list, which escapes plain-string messages. The report page accepts the result only from its own origin. Before it inserts the messages, it keeps only list, text and link tags. On those tags, it keeps only the `href`, `title` and `class` attributes. It drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes links with a `data:`, `javascript:` or `vbscript:` URL.
- **Names, labels and time**: inserted as plain text.
- **Exceptions from steps**: logged with their full text. The page shows a generic failure message, because exception text can hold credentials or response data.
- **Render array from `build()`**: rendered by Drupal, which filters a plain-string `#markup` with `Xss::filterAdmin()`. The filter removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so put text from the service you check in `#plain_text`, or escape it with `Html::escape()`. Drupal outputs a `Markup` object as it is, so wrap only your own markup in `Markup::create()`. To run a script, use a browser check.
- **Browser check scripts**: run in a sandboxed frame, and their step messages show as plain text. [Browser checks](#browser-checks) covers what a script can reach.
- **Notification emails and stored results**: hold step messages as plain text, with the tags removed from markup. A notification shows each recipient which checks fail and why, so list only people who may see the report page.
- **Report link in notification emails**: takes its host from the request that runs cron. Set `trusted_host_patterns` in `settings.php`, or run cron with `drush --uri=https://example.com cron`, so a forged `Host` header can't change the link.

</details>

### Browser checks

<details>
<summary>Show what a browser check's script can and can't reach</summary>

A browser check's script runs in an `<iframe>` with `sandbox="allow-scripts"`, so the browser gives the script an opaque origin. The frame's page also sends a `Content-Security-Policy` with the same sandbox, so the page stays sandboxed when someone opens its URL directly.

The script can't read the report page, your site's cookies or its storage. It can't submit forms, open windows or navigate the report page. Drupal sets the session cookie with `SameSite=Lax` by default, so the browser leaves the cookie off the script's requests to your site. A site that sets `SameSite=None` lets the cookie go with a credentialed request, but CORS still keeps the script from reading your site's responses. The script can load scripts, styles and images from any host and call any host, so a vendor's SDK works as it does on a normal page.

The frame's page renders for an anonymous visitor. The site first checks that the person viewing the report may see the check. It then renders the page and its `drupalSettings` as the anonymous user.

The report page accepts a message only from the frame of its own check, and takes the check from that frame, never from the message. It forwards a server call only when the check lists its name, or when the integration implements `ServerCallHandlerInterface`. It sends the call with the viewer's session and a CSRF token. The site runs the handler only after it checks the permission, and the access of the integration and the check.

</details>

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
