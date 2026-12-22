# Get started

Follow this page to see working checks on the report page, add an integration of your own and run it on a schedule. It's for Drupal developers who are new to Integration Report. At the end, your API has a check that runs each time you open the report page. Cron also runs it every hour and emails you when it starts failing or recovers.

## Before you begin

- A site on Drupal 11.5 or newer, or Drupal 12, with PHP 8.3 or newer
- Composer and Drush
- A custom module of your own to hold the integration. This page calls it `my_module`
- A user with the **Access integration report** and **Administer integration report** permissions, such as an administrator

## See the example checks

The Integration Report Example module adds 2 integrations that check example.com, so you can see the report page work before you write code.

1. Install Integration Report and the example module:

   ```bash
   composer require 'drupal/integration_report:^3.0@alpha'
   drush pm:install integration_report integration_report_example
   ```

2. Open **Reports > Integration report** at `/admin/reports/integrations`. The page lists the **Example site** and **Example browser check** integrations, each as a collapsed heading with its result.

3. Click the **Example site** heading. It holds 2 checks:

   - **Home page** runs 2 shipped steps: the home page of example.com answers, and it shows the text `Example Domain`.
   - **Content type** runs a custom step that reads the response of the step before it and passes when the response is HTML.

4. Click the **Home page** row. Confirm that each step shows its result, its time and its message.

The **Example browser check** integration runs a script in the browser that sends a value to the site and checks the answer. [Write a browser check](browser-checks.md) explains how.

The example module's code is in `modules/integration_report_example`. To remove its integrations from the report page, uninstall it:

```bash
drush pm:uninstall integration_report_example
```

## Add your own integration

An integration is a plugin class in your module. It describes 1 outside system, and its `define()` method adds the checks of that system and the steps of each check. [How Integration Report works](concepts.md) explains the 3 levels.

To add an integration that checks an API from `my_module`:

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

   Replace the URLs with the ones of your API, and `"status":"ok"` with text that your API's health response contains. The attribute names the integration, and `define()` adds its checks and their steps. The plugin manager finds the class by its attribute, so it needs no service definition.

2. Rebuild the caches, so Drupal discovers the new plugin:

   ```bash
   drush cache:rebuild
   ```

3. Open `/admin/reports/integrations`. Confirm that the **My API** heading shows **OK**. Click the heading, then click the **Health endpoint** row to see the result of each step.

When a step fails, the row turns red and shows the message of the failed step. [Read the report page](report-page.md) explains each result.

## Run your checks every hour

Your check runs on the report page only while someone has it open. It also joins scheduled runs on cron after you set an interval. To run it every hour and email yourself when it starts failing or recovers:

1. Set the interval in seconds:

   ```bash
   drush config:set integration_report.settings interval 3600
   ```

2. Set the recipients, with your own email address in place of `ops@example.com`:

   ```bash
   drush config:set integration_report.settings recipients --input-format=yaml "['ops@example.com']"
   ```

3. Run the checks once:

   ```bash
   drush integration-report:run
   ```

   The command prints a table with the **Integration**, **Check**, **Status**, **Time (ms)** and **Message** of each check. Confirm that it lists the **Health endpoint** check of **My API**.

Cron must run at least once an hour for the schedule to keep up. [Scheduled runs and notifications](scheduled-runs.md) covers the settings form and the **Scheduled runs** tab.

## What's next

- [How Integration Report works](concepts.md) - Live and scheduled checks, and how to split a service into checks.
- [Write steps](steps.md) - Shipped steps, certificate checks and steps of your own.
- [Integrations and checks](integrations.md) - Every setting of an integration and a check.
