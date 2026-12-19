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

[Features](#features) · [Installation](#installation) · [Post-installation](#post-installation) · [Add a report](#add-a-report) · [Report settings](#report-settings) · [Report results](#report-results) · [Community documentation](#community-documentation) · [Contributing](#contributing) · [Security](#security)

</div>

---

![The Integration report page with 2 example reports, each showing OK and its response time](.github/assets/screenshot.png)

**Integration Report** shows on 1 page whether the 3rd-party services your Drupal site calls are working. It's for developers and site maintainers whose sites depend on outside APIs. You write a report class for each API endpoint, and the page shows each report's result, response time and messages. You can also write a report for a module that has no status page of its own.

## Features

- **All checks on 1 page** - See the result, response time and messages of every integration check in 1 place.
- **Checks in your code** - Write each check as a PHP class in your own module, so it ships with your site's code.
- **Isolated checks** - Each check loads in its own `<iframe>`, so checks that redirect, such as single sign-on (SSO), still work.
- **Custom scripts and markup** - Add a JavaScript file and extra markup below the table for any report.
- **Per-environment reports** - Turn a report off in the environments where it doesn't apply, such as production.

## Installation

```bash
composer require drupal/integration_report
drush pm:install integration_report
```

## Post-installation

1. Grant the **Access integration report** permission to the roles that use the page. Drupal marks this permission as restricted, so grant it only to trusted roles.
2. Add a report for each service you want to check, as [Add a report](#add-a-report) describes.
3. Open **Reports > Integration report** at `/admin/reports/integrations`.

Integration Report has no settings page. A report is a class that extends `IntegrationReportBase`, registered as a service with the `integration_report` tag.

### Add a report

To add a report that checks an API endpoint from your module `my_module`:

1. Create `src/MyApiReport.php` in `my_module` with the following content:

   <details>
   <summary>Show <code>src/MyApiReport.php</code></summary>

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

   </details>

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

The array that `info()` returns takes 6 keys:

<details>
<summary>Show each key, its default and what it does</summary>

| Key | Default | Description |
|---|---|---|
| `name` | Empty | The name in the report's row. |
| `description` | Empty | The text under the name. |
| `js` | None | The URL of a JavaScript file that the page loads. Read [Scripts from the `js` setting](#scripts-from-the-js-setting) before you set it. |
| `use_callback` | `TRUE` | If `TRUE`, the row gets an `<iframe>` whose URL runs `callback()`. If `FALSE`, the callback URL returns 404 and the row keeps showing **Loading...**. |
| `secure_callback` | `NULL` | If `TRUE`, the `<iframe>` URL uses HTTPS. If `FALSE`, it uses HTTP. If `NULL`, it uses the protocol of the report page. |
| `access` | `TRUE` | If `FALSE`, the page leaves the report out and the callback URL returns 403. |

</details>

### Report results

Each row starts amber with **Loading...** in its **Result** column. The row changes after `callback()` returns:

| Result of `callback()` | Row | **Result** column |
|---|---|---|
| `success` is `TRUE` and the check takes under 10 seconds | Green | **OK** and the time |
| `success` is `FALSE` | Red, with its messages open | **FAIL** and the time |
| `success` is `TRUE` and the check takes 10 seconds or more | Amber | The time only |

Click a row to show or hide its messages.

## Additional requirements

None.

## Recommended modules

None.

## Similar projects

None.

## Supporting this project

- [GitHub Sponsors for DrevOps](https://github.com/sponsors/drevops) - Funds DrevOps, the maintainers of Integration Report.

## Community documentation

- [integration_report.api.php](integration_report.api.php) - Documents the methods that a report class implements.
- [Integration Report Example module](modules/integration_report_example) - Holds 2 working reports. Run `drush pm:install integration_report_example` to add them to the page.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for local development, building the site, checking coding standards and running the tests. Maintainers release new versions as [RELEASING.md](RELEASING.md) describes.

## Security

Every page of the module requires the **Access integration report** permission. The page lists your site's integrations and runs their checks on each visit, so grant the permission only to trusted roles.

### How the page handles report output

A report's messages can hold text from the service it checks, such as an error from an API response. The page treats each part of a report's output as follows:

<details>
<summary>Show how the page treats <code>callback()</code> messages, <code>statusPage()</code> markup and <code>js</code> scripts</summary>

- **Messages from `callback()`**: the callback page renders them as an item list, which escapes plain strings. The report page accepts the result only from its own origin. Before it inserts the messages, it keeps only list, text and link tags. On those tags, it keeps only the `href`, `title` and `class` attributes. It drops `script`, `style`, `iframe`, `object`, `embed` and form elements with their content, and removes links with a `data:`, `javascript:` or `vbscript:` URL.
- **Report name and response time**: inserted as plain text.
- **Markup from `statusPage()`**: filtered with `Xss::filterAdmin()`, which removes `script`, `style` and `iframe` elements, `on*` and `style` attributes and `javascript:` URLs. The filter keeps tags such as `img` and `a`, so escape text from the service you check with `Html::escape()` before you add it. To load a script for the report, use the `js` setting.
- **Script from the `js` setting**: runs on the page as it is. [Scripts from the `js` setting](#scripts-from-the-js-setting) covers what the script can do.

</details>

### Scripts from the `js` setting

Point `js` at a file in your own codebase, or at a 3rd-party script that your site already loads for logged-in administrators.

<details>
<summary>Show the risks of a <code>js</code> script on the report page</summary>

The browser runs the `js` script on the report page with the session of the person viewing the report. That person holds the restricted **Access integration report** permission and is usually an administrator. The script can't read the session cookie, because Drupal marks it `HttpOnly`. It can still send requests as that person, such as submitting an administrator form or reading an administrator page.

When `js` points at a 3rd-party host, the vendor controls the script. If the vendor or its content delivery network (CDN) is compromised, the changed script runs on the report page, and Integration Report can't detect or filter it.

Every page of your site shares 1 origin and 1 session. A script on the report page can do as much as the same script on any other page that a logged-in administrator opens. The report page adds new exposure in 2 cases:

- Your site loads the script only on the report page.
- Your site keeps the script away from administrators, for example on administration routes or for administrator roles.

</details>

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes.

---
_This repository was created using the [Eddy](https://github.com/drevops/eddy) project template_
