# Integrations and checks

This page lists what you can set on an integration plugin and on each of its checks. It's for developers with a first integration, such as the one that [Get started](getting-started.md) adds.

## Integration settings

The `#[Integration]` attribute takes the following properties:

| Property | Default | Description |
|---|---|---|
| `id` | Required | The plugin ID, which appears in the check URLs. Prefix it with your module name to keep it unique. |
| `label` | Required | The name of the integration on the page. |
| `description` | Empty | The text under the name. |
| `weight` | `0` | The order on the page. Lower weights come first, and integrations with the same weight sort by label. |
| `https` | `NULL` | If `TRUE`, the check `<iframe>` URLs use HTTPS. If `FALSE`, they use HTTP. If `NULL`, they use the protocol of the report page. |
| `deriver` | None | A deriver class that makes several integrations from 1 class, such as 1 integration per configured endpoint. |

An integration implements `define()` and can also override the following methods:

| Method | Default | Description |
|---|---|---|
| `access()` | `TRUE` | If `FALSE`, the page and scheduled runs leave the integration out, and its check URLs return 403. |
| `build()` | Empty | A render array that the page shows below the checks of the integration. |

To add content below the checks of an integration, return a render array from `build()`. [How the page handles report output](../README.md#how-the-page-handles-report-output) covers what the page escapes.

`IntegrationBase` autowires each constructor argument after the first 3 by its type, so an integration that needs a service adds it to its constructor and needs no `create()` method. The example module's `ExampleBrowserIntegration` takes the module extension list this way:

```php
public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ModuleExtensionList $moduleList) {
  parent::__construct($configuration, $plugin_id, $plugin_definition);
}
```

## Check settings

`$integration->check($id, $label)` returns a builder with the following methods:

| Method | Default | Description |
|---|---|---|
| `step($step)` | None | Adds a server step. Steps run in the order you add them. |
| `browser($script)` | None | Makes the check a browser check. [Write a browser check](browser-checks.md) describes it and the `page()`, `data()` and `serverCall()` methods, which you call after `browser()`. |
| `description($text)` | Empty | The text under the check's label. |
| `slowAfter($milliseconds)` | `10000` | The time from which a passing check shows as slow, at least `1`. |
| `access($access)` | `TRUE` | If `FALSE`, the page and scheduled runs leave the check out, and its URLs return 403. |
| `runOn($runOn)` | `RunOn::Both` | When the check runs, as [Choose when a check runs](concepts.md#choose-when-a-check-runs) describes. |

A check has server steps or a browser script, never both. Check and step IDs and server call names use lowercase letters, digits and underscores. A check ID is unique within its integration, and a step ID or a server call name within its check.

To show a check only where its API key is set, and as slow from 2 seconds:

```php
$integration->check('auth', $this->t('API key'))
  ->step(new HttpStatusStep('balance', $this->t('Balance endpoint accepts the key'), 'https://api.example.com/balance'))
  ->slowAfter(2000)
  ->access(Settings::get('example_module_api_key') !== NULL);
```

`access()` on the integration or the check keeps it off the page and out of scheduled runs in the environments where it doesn't apply, such as production.

## Change another module's integration

To hide or reorder the integration of another module, implement `hook_integration_report_info_alter()`, such as in `my_module.module`. It receives the plugin definitions, keyed by plugin ID. Each definition holds the properties of the attribute, plus `class` and `provider`:

```php
function my_module_integration_report_info_alter(array &$definitions): void {
  // Hide an integration of another module.
  unset($definitions['other_module_integration']);

  // Move an integration to the top of the report page.
  if (isset($definitions['example_module_payments'])) {
    $definitions['example_module_payments']['weight'] = -10;
  }
}
```

[integration_report.api.php](../integration_report.api.php) documents the hook and holds a full integration example.
