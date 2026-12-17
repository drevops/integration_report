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

Integration Report checks the 3rd-party services your Drupal site calls and shows every result on 1 page. You write a report plugin for each API endpoint, and the page shows each report's result, response time and messages. You can also write a report for a module that has no status page of its own.

## Features

- 1 page lists every report: **Reports > Integration report**, at `/admin/reports/integrations`.
- A report is 1 plugin class with an `#[IntegrationReport]` attribute, and it needs no service definition.
- Each report's check loads in its own `<iframe>`, which suits checks that redirect, such as single sign-on (SSO).
- A report can attach its own asset libraries and render content below the table.
- A report whose `access()` returns `FALSE` stays off the page, such as in production.
- Another module can hide or reorder reports with `hook_integration_report_info_alter()`.

## Installation

The module requires Drupal 11.5 or newer, or Drupal 12, and PHP 8.3 or newer. Install it with Composer and enable it with Drush:

```bash
composer require drupal/integration_report
drush pm:install integration_report
```

Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.

## Usage

A report is a plugin: a class in the `src/Plugin/IntegrationReport/` directory of your module. The class extends `IntegrationReportBase` and carries the `#[IntegrationReport]` attribute.

### Add a report

To add a report that checks an API endpoint from your module `my_module`:

1. Create `src/Plugin/IntegrationReport/MyApiReport.php` in `my_module` with the following content:

   ```php
   <?php

   declare(strict_types=1);

   namespace Drupal\my_module\Plugin\IntegrationReport;

   use Drupal\Core\StringTranslation\TranslatableMarkup;
   use Drupal\integration_report\Attribute\IntegrationReport;
   use Drupal\integration_report\IntegrationReportBase;
   use GuzzleHttp\ClientInterface;
   use GuzzleHttp\Exception\GuzzleException;

   #[IntegrationReport(
     id: 'my_module_api',
     label: new TranslatableMarkup('My API'),
     description: new TranslatableMarkup('Checks the My API health endpoint.'),
   )]
   class MyApiReport extends IntegrationReportBase {

     public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ClientInterface $httpClient) {
       parent::__construct($configuration, $plugin_id, $plugin_definition);
     }

     public function callback(): array {
       $url = 'https://api.example.com/health';

       try {
         $response = $this->httpClient->request('GET', $url, ['http_errors' => FALSE]);
       }
       catch (GuzzleException $exception) {
         return [
           'success' => FALSE,
           'messages' => [$this->t('The request failed: @message', ['@message' => $exception->getMessage()])],
         ];
       }

       $code = $response->getStatusCode();

       return [
         'success' => $code === 200,
         'messages' => [$this->t('HTTP status: @code', ['@code' => $code])],
       ];
     }

   }
   ```

   Replace `https://api.example.com/health` with the URL of your endpoint. The attribute sets the report's settings, and `callback()` runs the check. `IntegrationReportBase` autowires each constructor argument after the first 3 by its type, so the HTTP client needs no `create()` method.

2. Rebuild the caches, so Drupal discovers the new plugin:

   ```bash
   drush cache:rebuild
   ```

3. Open `/admin/reports/integrations`. Confirm that the **My API** row shows **OK** and the response time.

`callback()` returns 2 keys: `success` is a boolean, and `messages` is a list of strings or `$this->t()` values that the row shows. When `callback()` throws an exception, the page logs it and shows the row as failed with a generic message. To show a specific message, catch the exceptions your check can throw.

To add content below the table, return a render array from `build()`. [How the page handles report output](#how-the-page-handles-report-output) covers what the page escapes.

### Report settings

The `#[IntegrationReport]` attribute takes the following properties:

| Property | Default | Description |
|---|---|---|
| `id` | Required | The plugin ID, which appears in the callback URL. Prefix it with your module name to keep it unique. |
| `label` | Required | The name in the report's row. |
| `description` | Empty | The text under the name. |
| `weight` | `0` | The row order. Lower weights come first, and reports with the same weight sort by label. |
| `useCallback` | `TRUE` | If `TRUE`, the row gets an `<iframe>` whose URL runs `callback()`. If `FALSE`, the callback URL returns 404 and the row keeps showing **Loading...**. |
| `secureCallback` | `NULL` | If `TRUE`, the `<iframe>` URL uses HTTPS. If `FALSE`, it uses HTTP. If `NULL`, it uses the protocol of the report page. |
| `libraries` | None | Asset libraries that the page attaches, such as `['my_module/api_report']`. Read [Scripts from report libraries](#scripts-from-report-libraries) before you add one. |
| `deriver` | None | A deriver class that makes several reports from 1 class, such as 1 report per configured endpoint. |

A report can also override the following methods:

| Method | Default | Description |
|---|---|---|
| `access()` | `TRUE` | If `FALSE`, the page leaves the report out and the callback URL returns 403. |
| `build()` | Empty | A render array that the page shows below the table. |
| `getLibraries()` | The `libraries` property | The libraries to attach, for a report that picks them at runtime. |

To change the report of another module, implement `hook_integration_report_info_alter()`, as [integration_report.api.php](integration_report.api.php) shows.

### Report results

Each row starts amber with **Loading...** in its **Result** column. The row changes after `callback()` returns:

| Result of `callback()` | Row | **Result** column |
|---|---|---|
| `success` is `TRUE` and the check takes under 10 seconds | Green | **OK** and the time |
| `success` is `FALSE` | Red, with its messages open | **FAIL** and the time |
| `success` is `TRUE` and the check takes 10 seconds or more | Amber | The time only |

Click a row to show or hide its messages.

### Examples

[integration_report.api.php](integration_report.api.php) documents the attribute, the methods that a report implements and the alter hook. The Integration Report Example module in `modules/integration_report_example` holds 2 working reports. Enable it to see them on the page:

```bash
drush pm:install integration_report_example
```

### Upgrade from 2.x

In 3.x, a report is a plugin instead of a tagged service. 3.x requires Drupal 11.5 or newer, which autowires plugin constructors. To move a 2.x report:

1. Move the class into `src/Plugin/IntegrationReport/`, and change its namespace to `Drupal\my_module\Plugin\IntegrationReport`.
2. Replace `info()` with an `#[IntegrationReport]` attribute. Add an `id`, and rename `name` to `label`, `use_callback` to `useCallback` and `secure_callback` to `secureCallback`.
3. Change the constructor to take `array $configuration, string $plugin_id, mixed $plugin_definition` and then your own services. Pass the first 3 arguments to `parent::__construct()`, and remove the `TranslationInterface` and `RendererInterface` arguments.
4. Delete the report's entry from the `services.yml` file of your module.
5. Move the `priority` of the service tag to the `weight` of the attribute, with its sign flipped. In 2.x a higher priority came first, and in 3.x a lower weight comes first.
6. Replace the `js` URL with a library in the `*.libraries.yml` file of your module, and list the library in `libraries`. For a script on another host, declare it in the library with `type: external`.
7. Replace `statusPage()` with `build()`, which returns `['#markup' => $markup]` or another render array.
8. Replace the `access` key of `info()` with an `access()` method.
9. Update any code that builds the callback URL or reads the page markup. The URL and the `data-status-result` and `data-debug-result` attributes hold the plugin ID in place of the short class name.

A 2.x report before the move:

```php
class MyApiReport extends IntegrationReportBase {

  public function __construct(TranslationInterface $translation, RendererInterface $renderer, protected ClientInterface $httpClient) {
    parent::__construct($translation, $renderer);
  }

  public function info(): array {
    return ['name' => $this->t('My API'), 'js' => '/modules/custom/my_module/js/api.js'];
  }

}
```

The same report in 3.x:

```php
#[IntegrationReport(
  id: 'my_module_api',
  label: new TranslatableMarkup('My API'),
  libraries: ['my_module/api_report'],
)]
class MyApiReport extends IntegrationReportBase {

  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ClientInterface $httpClient) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

}
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Every page of the module requires the **Access integration report** permission. The page lists your site's integrations and runs their checks on each visit, so grant the permission only to trusted roles.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

### How the page handles report output

A report's messages can hold text from the service it checks, such as an error from an API response. The page treats each part of a report's output as follows:

- **Messages from `callback()`**: the callback page renders them as an item list, which escapes plain strings. The report page accepts the result only from its own origin. Before it inserts the messages, it keeps only list, text and link tags. On those tags, it keeps only the `href`, `title` and `class` attributes. It drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes links with a `data:`, `javascript:` or `vbscript:` URL.
- **Report name and response time**: inserted as plain text.
- **Exceptions from `callback()`**: logged with their full text. The page shows a generic failure message, because exception text can hold credentials or response data.
- **Render array from `build()`**: rendered by Drupal, which filters a plain-string `#markup` with `Xss::filterAdmin()`. The filter removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so put text from the service you check in `#plain_text`, or escape it with `Html::escape()`. Drupal outputs a `Markup` object as it is, so wrap only your own markup in `Markup::create()`. To load a script for the report, use a library.
- **Scripts from report libraries**: run on the page as they are. [Scripts from report libraries](#scripts-from-report-libraries) covers what a script can do.

### Scripts from report libraries

The browser runs the scripts of a report library on the report page with the session of the person viewing the report. That person holds the restricted **Access integration report** permission and is usually an administrator. The script can't read the session cookie, because Drupal marks it `HttpOnly`. It can still send requests as that person, such as submitting an administrator form or reading an administrator page.

When a library loads a script from a 3rd-party host, the vendor controls the script. If the vendor or its content delivery network (CDN) is compromised, the changed script runs on the report page, and Integration Report can't detect or filter it.

Every page of your site shares 1 origin and 1 session. A script on the report page can do as much as the same script on any other page that a logged-in administrator opens. The report page adds new exposure in 2 cases:

- Your site loads the script only on the report page.
- Your site keeps the script away from administrators, for example on administration routes or for administrator roles.

Load scripts from your own codebase, or 3rd-party scripts that your site already loads for logged-in administrators.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
