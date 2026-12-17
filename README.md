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

Integration Report checks the 3rd-party services your Drupal site calls and shows every result on 1 page. You write a report class for each API endpoint, and the page shows each report's result, response time and messages. You can also write a report for a module that has no status page of its own.

## Features

- 1 page lists every report: **Reports > Integration report**, at `/admin/reports/integrations`.
- Each report's check loads in its own `<iframe>`, which suits checks that redirect, such as single sign-on (SSO).
- A report can run its own script in a sandboxed `<iframe>`, attach a library to the page and add markup below the table.
- A report whose `info()` returns `'access' => FALSE` stays off the page, such as in production.

## Installation

The module requires Drupal 11.4 or newer, or Drupal 12, and PHP 8.3 or newer. Install it with Composer and enable it with Drush:

```bash
composer require drupal/integration_report
drush pm:install integration_report
```

Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.

## Usage

A report is a class that extends `IntegrationReportBase`, registered as a service with the `integration_report` tag.

### Add a report

To add a report that checks an API endpoint from your module `my_module`:

1. Create `src/MyApiReport.php` in `my_module` with the following content:

   ```php
   <?php

   declare(strict_types=1);

   namespace Drupal\my_module;

   use Drupal\Core\Render\RendererInterface;
   use Drupal\Core\StringTranslation\TranslationInterface;
   use Drupal\integration_report\IntegrationReportBase;
   use GuzzleHttp\ClientInterface;
   use GuzzleHttp\Exception\GuzzleException;

   class MyApiReport extends IntegrationReportBase {

     public function __construct(
       TranslationInterface $translation,
       RendererInterface $renderer,
       protected ClientInterface $httpClient,
     ) {
       parent::__construct($translation, $renderer);
     }

     public function info(): array {
       return [
         'name' => $this->t('My API'),
         'description' => $this->t('Checks the My API health endpoint.'),
       ];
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

   Replace `https://api.example.com/health` with the URL of your endpoint. `info()` sets the report's settings, and `callback()` runs the check. Catch the exceptions your check can throw: an exception in `callback()` leaves the row on **Loading...**.

2. Register the class in `my_module.services.yml`. Pass the 2 services that `IntegrationReportBase` requires and the HTTP client, and tag the service with `integration_report`:

   ```yaml
   services:
     my_module.my_api_report:
       class: Drupal\my_module\MyApiReport
       arguments: ['@string_translation', '@renderer', '@http_client']
       tags:
         - { name: integration_report }
   ```

   To change the order of the rows, add a `priority` to the tag, such as `{ name: integration_report, priority: 10 }`. The default priority is `0`, and rows with a higher priority come first.

3. Rebuild the caches:

   ```bash
   drush cache:rebuild
   ```

4. Open `/admin/reports/integrations`. Confirm that the **My API** row shows **OK** and the response time.

`callback()` returns 2 keys: `success` is a boolean, and `messages` is a list of strings or `$this->t()` values that the row shows. To add markup below the table, return it as a string from `statusPage()`. [How the page handles report output](#how-the-page-handles-report-output) covers what the page escapes.

### Report settings

The array that `info()` returns takes the following keys:

| Key | Default | Description |
|---|---|---|
| `name` | Empty | The name in the report's row. |
| `description` | Empty | The text under the name. |
| `js` | None | The URL of a script that runs in a sandboxed `<iframe>` for the report. Read [Scripts from the `js` setting](#scripts-from-the-js-setting) before you set it. |
| `libraries` | None | A list of libraries that the report page attaches, such as `my_module/status`. Read [Scripts that need the report page](#scripts-that-need-the-report-page) before you set it. |
| `use_callback` | `TRUE` | If `TRUE`, the row gets an `<iframe>` whose URL runs `callback()`. If `FALSE`, the callback URL returns 404 and the row keeps showing **Loading...**. |
| `secure_callback` | `NULL` | If `TRUE`, the `<iframe>` URL uses HTTPS. If `FALSE`, it uses HTTP. If `NULL`, it uses the protocol of the report page. |
| `access` | `TRUE` | If `FALSE`, the page leaves the report out and the callback URL returns 403. |

### Report results

Each row starts amber with **Loading...** in its **Result** column. The row changes after `callback()` returns:

| Result of `callback()` | Row | **Result** column |
|---|---|---|
| `success` is `TRUE` and the check takes under 10 seconds | Green | **OK** and the time |
| `success` is `FALSE` | Red, with its messages open | **FAIL** and the time |
| `success` is `TRUE` and the check takes 10 seconds or more | Amber | The time only |

A report with a `js` script gets a second result when the script calls `IntegrationReport.report()`. A failure from either result keeps the row red.

Click a row to show or hide its messages.

### Examples

[integration_report.api.php](integration_report.api.php) documents the methods that a report class implements. The Integration Report Example module in `modules/integration_report_example` holds 2 working reports. Enable it to see them on the page:

```bash
drush pm:install integration_report_example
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
- **Markup from `statusPage()`**: filtered with `Xss::filterAdmin()`, which removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so escape text from the service you check with `Html::escape()` before you add it. To load a script for the report, use the `js` or `libraries` setting.
- **Script from the `js` setting**: runs in a sandboxed `<iframe>`, and its messages appear as plain text. [Scripts from the `js` setting](#scripts-from-the-js-setting) covers what the script can do.

### Scripts from the `js` setting

The page loads each report's `js` script in its own `<iframe>`, from `/admin/reports/integrations/{report_class}/sandbox`. The `<iframe>` has the `sandbox="allow-scripts"` attribute. The sandbox page also sends a `Content-Security-Policy` header with the same sandbox, so the script stays sandboxed when someone opens that URL directly.

The sandbox gives the script an opaque origin, so the script can't read the report page or your site's pages, cookies or storage. It also can't post a result for another report, submit forms, open new windows, navigate the report page or embed frames. The script can load scripts, images, styles and fonts from any host, and send requests to any host. The sandbox page loads only the script, so `Drupal`, `drupalSettings` and jQuery aren't available.

Set `js` to an absolute URL or a path that starts with `/`. A relative path resolves against the sandbox URL.

To report a result for the row, call `IntegrationReport.report()` from the script:

```js
IntegrationReport.report(true, ['The SDK loaded.']);
```

The first argument is `true` for a pass, and any other value is a fail. The second argument is a list of messages, which the row shows as plain text. The page takes the first call only. The time in the row runs from the start of the sandbox page to the call. A script that doesn't call `IntegrationReport.report()` leaves the row to its callback result.

### Scripts that need the report page

To run a script on the report page itself, such as a script that needs `Drupal` or `drupalSettings`, declare it as a library in your module's `*.libraries.yml` file. Then list the library in the `libraries` setting of `info()`:

```php
'libraries' => ['my_module/status'],
```

The page attaches the libraries of every report it shows. A library script runs with the session of the person viewing the report, who is usually an administrator. List only libraries from your own codebase.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
