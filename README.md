<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=200px src="logo.png" alt="Integration Report Drupal module"></a>
</div>

<h1 align="center">Integration Report Drupal module</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/integration_report.svg)](https://github.com/drevops/integration_report/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/integration_report.svg)](https://github.com/drevops/integration_report/pulls)
[![Test](https://github.com/drevops/integration_report/actions/workflows/test.yml/badge.svg)](https://github.com/drevops/integration_report/actions/workflows/test.yml)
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

![The Integration report page with 2 example reports, each showing OK and its response time](.github/assets/screenshot.png)

Integration Report checks the 3rd-party services your Drupal site calls and shows every result on 1 page. You write an integration plugin for each service, and define its checks and their steps. The page shows each check's result, time and step results. You can also write an integration for a module that has no status page of its own.

## Features

- 1 page lists every integration: **Reports > Integration report**, at `/admin/reports/integrations`.
- An integration is 1 plugin class with an `#[Integration]` attribute, and it needs no service definition.
- An integration defines its checks with a typed builder, and each check runs its steps in order.
- Shipped step classes check an HTTP status or the text of a response, and a custom step is 1 PHP method.
- Each check runs in its own `<iframe>`, which suits checks that redirect, such as single sign-on (SSO).
- An integration or a single check can stay off the page, such as in production.
- Another module can hide or reorder integrations with `hook_integration_report_info_alter()`.

## Installation

The module requires Drupal 11.5 or newer, or Drupal 12, and PHP 8.3 or newer. Install it with Composer and enable it with Drush:

```bash
composer require drupal/integration_report
drush pm:install integration_report
```

Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.

## Usage

The report page is built from 3 levels:

| Level | What it is | Example | On the page |
|---|---|---|---|
| Integration | 1 outside system your site depends on, defined by 1 plugin class | Stripe | A heading row |
| Check | 1 part of the integration that can break on its own | Payments API | A row with a result |
| Step | 1 test inside a check, with 1 result | API answers with HTTP 200 | A line in the row's messages |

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

3. Open `/admin/reports/integrations`. Confirm that the **Health endpoint** row under **My API** shows **OK** and the time. Click the row to see the result of each step.

To add content below the table, return a render array from `build()`. [How the page handles report output](#how-the-page-handles-report-output) covers what the page escapes.

### Write steps

A step is an object that implements `StepInterface`. Its `run()` method returns a `StepResult`, created with `StepResult::pass()`, `StepResult::fail()` or `StepResult::skipped()`, each with an optional message.

The module ships 2 step classes:

| Class | Passes when |
|---|---|
| `HttpStatusStep` | The URL answers with the expected status code, `200` by default. It also takes the HTTP method |
| `ResponseContainsStep` | The URL answers with a body that contains the given text |

Both steps fail with a message when the site can't connect to the URL.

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

### Integration settings

The `#[Integration]` attribute takes the following properties:

| Property | Default | Description |
|---|---|---|
| `id` | Required | The plugin ID, which appears in the check URLs. Prefix it with your module name to keep it unique. |
| `label` | Required | The name of the integration on the page. |
| `description` | Empty | The text under the name. |
| `weight` | `0` | The order on the page. Lower weights come first, and integrations with the same weight sort by label. |
| `https` | `NULL` | If `TRUE`, the check `<iframe>` URLs use HTTPS. If `FALSE`, they use HTTP. If `NULL`, they use the protocol of the report page. |
| `libraries` | None | Asset libraries that the page attaches, such as `['my_module/api_report']`. Read [Scripts from integration libraries](#scripts-from-integration-libraries) before you add one. |
| `deriver` | None | A deriver class that makes several integrations from 1 class, such as 1 integration per configured endpoint. |

An integration implements `define()` and can also override the following methods:

| Method | Default | Description |
|---|---|---|
| `access()` | `TRUE` | If `FALSE`, the page leaves the integration out and its check URLs return 403. |
| `build()` | Empty | A render array that the page shows below the table. |
| `getLibraries()` | The `libraries` property | The libraries to attach, for an integration that picks them at runtime. |

`IntegrationBase` autowires each constructor argument after the first 3 by its type, so an integration that needs a service adds it to its constructor and needs no `create()` method.

To change the integration of another module, implement `hook_integration_report_info_alter()`, as [integration_report.api.php](integration_report.api.php) shows.

### Check settings

`$integration->check($id, $label)` returns a builder with the following methods:

| Method | Default | Description |
|---|---|---|
| `step($step)` | Required | Adds a step. Steps run in the order you add them. |
| `description($text)` | Empty | The text under the check's label. |
| `slowAfter($milliseconds)` | `10000` | The time from which a passing check shows as slow. |
| `access($access)` | `TRUE` | If `FALSE`, the page leaves the check out and its URL returns 403. |

Check and step IDs use lowercase letters, digits and underscores. A check ID is unique within its integration, and a step ID within its check.

### Results

Each check row starts amber with **Loading...** in its **Result** column. The steps run in order, and the row changes after they finish:

| Steps | Row | **Result** column |
|---|---|---|
| Every step passes in less than the slow time | Green | **OK** and the time |
| Every step passes, but they take the slow time or longer | Amber | **SLOW** and the time |
| A step fails | Red, with its messages open | **FAIL** and the time |

After a step fails, the remaining steps of the check don't run, and the row lists them as **Skipped**. Click a row to show or hide its step results.

### Group your checks

- **1 integration per outside system** you depend on, such as Stripe, Salesforce or your single sign-on provider.
- **1 check per thing that breaks on its own.** If a failure needs a different fix or a different person, it's a separate check, such as "Payments API" and "Webhooks".
- **Steps follow a real request:** reach the service, sign in, do a real operation, then check the answer. Make each step test 1 thing, so the failed step names what broke.

### Examples

[integration_report.api.php](integration_report.api.php) documents the attribute, the methods that an integration implements and the alter hook. The Integration Report Example module in `modules/integration_report_example` holds 2 working integrations. Enable it to see them on the page:

```bash
drush pm:install integration_report_example
```

### Upgrade from 2.x

In 3.x, an integration is a plugin instead of a tagged service, and it defines checks and steps instead of a `callback()` method. 3.x requires Drupal 11.5 or newer, which autowires plugin constructors. To move a 2.x report:

1. Move the class into `src/Plugin/Integration/`, change its namespace to `Drupal\my_module\Plugin\Integration`, and extend `IntegrationBase`.
2. Replace `info()` with an `#[Integration]` attribute. Add an `id`, rename `name` to `label` and `secure_callback` to `https`, and remove `use_callback`.
3. Replace `callback()` with `define()`. Turn each test that `callback()` ran into a step of a check, as [Write steps](#write-steps) shows. A message that `callback()` returned becomes the message of a step result.
4. Change the constructor to take `array $configuration, string $plugin_id, mixed $plugin_definition` and then your own services. Pass the first 3 arguments to `parent::__construct()`, and remove the `TranslationInterface` and `RendererInterface` arguments.
5. Delete the report's entry from the `services.yml` file of your module.
6. Move the `priority` of the service tag to the `weight` of the attribute, with its sign flipped. In 2.x a higher priority came first, and in 3.x a lower weight comes first.
7. Replace the `js` URL with a library in the `*.libraries.yml` file of your module, and list the library in `libraries`. For a script on another host, declare it in the library with `type: external`.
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

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Every page of the module requires the **Access integration report** permission. The page lists your site's integrations and runs their checks on each visit, so grant the permission only to trusted roles.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

### How the page handles report output

A step's message can hold text from the service it checks, such as an error from an API response. The page treats each part of an integration's output as follows:

- **Step messages**: the check page renders the step results as an item list, which escapes plain-string messages. The report page accepts the result only from its own origin. Before it inserts the messages, it keeps only list, text and link tags. On those tags, it keeps only the `href`, `title` and `class` attributes. It drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes links with a `data:`, `javascript:` or `vbscript:` URL.
- **Names, labels and time**: inserted as plain text.
- **Exceptions from steps**: logged with their full text. The page shows a generic failure message, because exception text can hold credentials or response data.
- **Render array from `build()`**: rendered by Drupal, which filters a plain-string `#markup` with `Xss::filterAdmin()`. The filter removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so put text from the service you check in `#plain_text`, or escape it with `Html::escape()`. Drupal outputs a `Markup` object as it is, so wrap only your own markup in `Markup::create()`. To load a script for the integration, use a library.
- **Scripts from integration libraries**: run on the page as they are. [Scripts from integration libraries](#scripts-from-integration-libraries) covers what a script can do.

### Scripts from integration libraries

The browser runs the scripts of an integration library on the report page with the session of the person viewing the report. That person holds the restricted **Access integration report** permission and is usually an administrator. The script can't read the session cookie, because Drupal marks it `HttpOnly`. It can still send requests as that person, such as submitting an administrator form or reading an administrator page.

When a library loads a script from a 3rd-party host, the vendor controls the script. If the vendor or its content delivery network (CDN) is compromised, the changed script runs on the report page, and Integration Report can't detect or filter it.

Every page of your site shares 1 origin and 1 session. A script on the report page can do as much as the same script on any other page that a logged-in administrator opens. The report page adds new exposure in 2 cases:

- Your site loads the script only on the report page.
- Your site keeps the script away from administrators, for example on administration routes or for administrator roles.

Load scripts from your own codebase, or 3rd-party scripts that your site already loads for logged-in administrators.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
