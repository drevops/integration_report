<div align="center">
  <a href="https://www.drupal.org/project/integration_report" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Integration Report logo"></a>
</div>

<h1 align="center">Integration Report</h1>

<p align="center"><strong>Health checks that run your own Drupal code.</strong></p>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/integration_report.svg)](https://github.com/drevops/integration_report/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/integration_report.svg)](https://github.com/drevops/integration_report/pulls)
[![Build, test and deploy](https://github.com/drevops/integration_report/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/integration_report/actions/workflows/test.yml)
[![codecov](https://codecov.io/gh/drevops/integration_report/graph/badge.svg)](https://codecov.io/gh/drevops/integration_report)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/integration_report)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-orange.svg)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/integration_report/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/integration_report)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18464/badge)](https://www.bestpractices.dev/projects/18464)

![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4.svg)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4.svg)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4.svg)
![Drupal 11](https://img.shields.io/badge/Drupal-11-006AA9.svg)
![Drupal 12](https://img.shields.io/badge/Drupal-12-004B7A.svg)

</div>

---

![The report page with every check passing and 2 checks expanded to their steps](.github/assets/screenshot.png)

**Integration Report** checks the 3rd-party services your Drupal site calls and shows every result on 1 page. Your checks can run the same code your site uses to connect to each service. It's for developers and site maintainers whose sites depend on outside APIs. You write an integration plugin for each service, and define its checks and their steps. The page shows each check's result, time and step results. You can also write an integration for a module that has no status page of its own.

- [Why check with your own code](#why-check-with-your-own-code)
- [Features](#features)
- [Installation](#installation)
- [Post-installation](#post-installation)
- [Usage](#usage)
  - [Live and scheduled checks](#live-and-scheduled-checks)
  - [Add an integration](#add-an-integration)
- [Documentation](docs/README.md)
  - [Get started](docs/getting-started.md)
- [Contributing](#contributing)
- [Security](#security)

## Why check with your own code

An uptime monitor calls a service from outside your site. It can report that the service is up while your site can't use it, such as after an API key expires. An Integration Report check runs inside your site and can call the classes your site already uses to connect to the service. A failure in your code, credentials, settings or network then shows on the report page.

For example, this check calls a `PaymentClient` service that a site uses to take payments:

```php
public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected PaymentClient $paymentClient) {
  parent::__construct($configuration, $plugin_id, $plugin_definition);
}

public function define(IntegrationBuilder $integration): void {
  $integration->check('account', $this->t('Payments account'))
    ->step(new CallbackStep('balance', $this->t('Site can read the balance'), $this->checkBalance(...)));
}

protected function checkBalance(StepContext $context): StepResult {
  $this->paymentClient->getBalance();

  return StepResult::pass();
}
```

Drupal injects the client by its class name. If your service has a different ID, add `#[Autowire(service: 'my_module.payment_client')]` to the argument, with your service's ID. If `getBalance()` throws an exception, the step fails and the site log has the details. [Write your own step](docs/steps.md#write-your-own-step) covers custom steps.

## Features

- **All checks on 1 page** - **Reports > Integration report**, at `/admin/reports/integrations`, groups the checks under their integrations and runs a check again on request.
- **Plugin per integration** - An integration is 1 plugin class with an `#[Integration]` attribute, and it needs no service definition.
- **Typed checks and steps** - An integration defines its checks with a typed builder, and each check runs its steps in order.
- **Ready-made steps** - Shipped step classes check an HTTP status, the text of a response or a TLS certificate, and a custom step is 1 PHP method.
- **Isolated checks** - Each check runs in its own `<iframe>`, which suits checks that redirect, such as single sign-on (SSO).
- **Browser checks** - A browser check runs a script in a sandboxed `<iframe>`, such as a vendor's JavaScript. The script can ask the site to run named server calls.
- **Scheduled runs and alerts** - Cron runs the server steps of your checks and emails you when a check starts failing or recovers. A settings form sets the schedule and the recipients, and a **Scheduled runs** tab lists what the schedule runs with each last result.
- **Per-environment checks** - An integration or a single check can stay off the page, such as in production.
- **Alter hook** - Another module can hide or reorder integrations with `hook_integration_report_info_alter()`.

## Installation

The module requires Drupal 11.5 or newer, or Drupal 12, and PHP 8.3 or newer. This README describes 3.x. Keep the version in the Composer command, because Composer installs 2.x without it until 3.x has a stable release:

```bash
composer require 'drupal/integration_report:^3.0@alpha'
drush pm:install integration_report
```

## Post-installation

1. Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.
2. Add an integration for each service you want to check, as [Add an integration](#add-an-integration) describes.
3. Open **Reports > Integration report** at `/admin/reports/integrations`.

To run the checks on a schedule, grant the **Administer integration report** permission to the roles that set it up, and follow [Scheduled runs and notifications](docs/scheduled-runs.md).

## Usage

An integration describes 1 outside system your site depends on, such as Stripe. It holds checks, each a part of that system that can break on its own, and each check runs its steps in order. [How Integration Report works](docs/concepts.md) explains the 3 levels.

### Live and scheduled checks

A check runs in 1 or both of 2 ways:

- **Live checks** run each time someone opens or reloads the report page, so the page shows the current state of each service.
- **Scheduled checks** run on cron at the interval you set, and each time you run `drush integration-report:run`. The site stores each last result and emails the recipients you set when a check starts failing or recovers.

By default, every check runs live. It also runs on the schedule after you set an interval, as [Scheduled runs and notifications](docs/scheduled-runs.md) describes. To run a check 1 way only, call `runOn()`, as [Choose when a check runs](docs/concepts.md#choose-when-a-check-runs) describes.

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

[Get started](docs/getting-started.md) walks through the example checks, this integration and an hourly scheduled run. The [documentation](docs/README.md) covers steps, browser checks, every setting and the upgrade from 2.x.

## Additional requirements

None.

## Recommended modules

None.

## Similar projects

None.

## Supporting this project

- [GitHub Sponsors for DrevOps](https://github.com/sponsors/drevops) - Funds DrevOps, the maintainers of Integration Report.

## Community documentation

- [Documentation](docs/README.md) - Explains how to write integrations, checks and steps, run them on a schedule and upgrade from 2.x.
- [integration_report.api.php](integration_report.api.php) - Documents the attribute, the methods that an integration implements, the alter hook and a notifier.
- [Integration Report Example module](modules/integration_report_example) - Holds 2 working integrations. Run `drush pm:install integration_report_example` to add them to the page.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards, running the tests and submitting a change. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

The report page, its **Scheduled runs** tab and its check URLs require the **Access integration report** permission. The page lists your site's integrations and runs their live checks on each visit, so grant the permission only to trusted roles. The settings form requires the **Administer integration report** permission. The form sets who gets the notification emails, so grant this permission only to trusted roles too.

### How the page handles report output

A step's message can hold text from the service it checks, such as an error from an API response. The page treats each part of an integration's output as follows:

<details>
<summary>Show how the page treats step messages, exceptions, <code>build()</code> output, browser scripts, notification emails and Drush output</summary>

- **Step messages**: the check page renders the step results as an item list, which escapes plain-string messages. The report page accepts the result only from its own origin. Before it inserts the messages, it keeps only list, text and link tags. On those tags, it keeps only the `href`, `title` and `class` attributes. It drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes the `href` of a link with a `data:`, `javascript:` or `vbscript:` URL.
- **Names, labels and time**: inserted as plain text.
- **URLs in the messages of the shipped HTTP steps**: shown without user info, and with `***` for each query string value. The path shows as it is, so send a secret in a header with a step of your own.
- **Exceptions from steps**: logged with their full text. The page shows a generic failure message, because exception text can hold credentials or response data.
- **Render array from `build()`**: rendered by Drupal, which filters a plain-string `#markup` with `Xss::filterAdmin()`. The filter removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so put text from the service you check in `#plain_text`, or escape it with `Html::escape()`. Drupal outputs a `Markup` object as it is, so wrap only your own markup in `Markup::create()`. To run a script, use a browser check.
- **Browser check scripts**: run in a sandboxed frame, and their step messages show as plain text. [What the script can reach](docs/browser-checks.md#what-the-script-can-reach) covers the sandbox, the session cookie and server calls.
- **Notification emails and stored results**: hold step messages as plain text, with the tags removed from markup and at most 1,000 characters for each message. A notification shows each recipient which checks fail and why, so list only people who may see the report page.
- **Report link in notification emails**: takes its host from the request that runs cron. Set `trusted_host_patterns` in `settings.php`, or run cron with `drush --uri=https://example.com cron`, so a forged `Host` header can't change the link.
- **Drush output**: `drush integration-report:run` prints step messages as plain text and replaces control characters with spaces. It adds a space after the `<` of a tag, so text from a service can't rewrite your terminal.

</details>

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
