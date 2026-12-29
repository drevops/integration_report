# Upgrade from 2.x

Follow this page to move a report written for Integration Report 2.x to a 3.x integration. It's for developers with a 2.x report class in their own module.

In 3.x, an integration is a plugin instead of a tagged service, and it defines checks and steps instead of a `callback()` method. 3.x requires Drupal 11.5 or newer, which autowires plugin constructors. To move a 2.x report:

1. Move the class into `src/Plugin/Integration/`, change its namespace to `Drupal\my_module\Plugin\Integration`, and extend `IntegrationBase`.
2. Replace `info()` with an `#[Integration]` attribute. Add an `id`, rename `name` to `label` and `secure_callback` to `https`, and remove `use_callback`.
3. Replace `callback()` with `define()`. Turn each test that `callback()` ran into a step of a check, as [Write steps](steps.md) shows. A message that `callback()` returned becomes the message of a step result.
4. Change the constructor to take `array $configuration, string $plugin_id, mixed $plugin_definition` and then your own services. Pass the first 3 arguments to `parent::__construct()`, and remove the `TranslationInterface` and `RendererInterface` arguments.
5. Delete the report's entry from the `services.yml` file of your module.
6. Move the `priority` of the service tag to the `weight` of the attribute, with its sign flipped. In 2.x a higher priority came first, and in 3.x a lower weight comes first.
7. Replace the `js` URL with a browser check, as [Write a browser check](browser-checks.md) shows. The script reports its steps with `IntegrationReport.step()` and finishes with `IntegrationReport.done()`.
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

After you move every report, update the module on your site:

1. Install 3.x of the module:

   ```bash
   composer require 'drupal/integration_report:^3.0@alpha'
   ```

2. Run the database updates, which add the [settings of scheduled runs](scheduled-runs.md#change-the-settings), then rebuild the caches:

   ```bash
   drush updatedb
   drush cache:rebuild
   ```

3. Open `/admin/reports/integrations`. Confirm that the integration's heading shows **OK**.
