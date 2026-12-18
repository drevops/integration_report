<?php

declare(strict_types=1);

namespace Drupal\integration_report_example\Plugin\Integration;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\integration_report_example\ExampleBrowserData;

/**
 * Example integration with a browser check that makes a server call.
 *
 * @codeCoverageIgnore
 */
#[Integration(
  id: 'integration_report_example_browser',
  label: new TranslatableMarkup('Example browser check'),
  description: new TranslatableMarkup('Runs a script in an isolated frame that asks the site to echo a value back.'),
  weight: 1,
)]
class ExampleBrowserIntegration extends IntegrationBase {

  /**
   * Constructs the integration.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list, autowired by type.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ModuleExtensionList $moduleList) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $script = Url::fromUri('base:' . $this->moduleList->getPath('integration_report_example') . '/js/example-browser-check.js')->toString();

    $integration->check('echo', $this->t('Server call round trip'))
      ->description($this->t('The script sends a value from PHP to the site and checks the answer.'))
      ->browser($script)
      ->data(new ExampleBrowserData('Hello from PHP'))
      ->serverCall('echo', $this->echoGreeting(...));
  }

  /**
   * Sends the greeting of the request back.
   *
   * @param \Drupal\integration_report\ServerCall\ServerCallRequest $request
   *   The server call, with a 'greeting' in its payload.
   */
  protected function echoGreeting(ServerCallRequest $request): ServerCallResponse {
    return ServerCallResponse::create(['greeting' => $request->getString('greeting')]);
  }

}
