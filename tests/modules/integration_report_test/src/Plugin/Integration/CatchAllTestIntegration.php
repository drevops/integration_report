<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\Integration;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\ServerCall\ServerCallHandlerInterface;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;

/**
 * Integration with a browser check whose server calls the catch-all handles.
 *
 * It is available only while the 'integration_report_test.catch_all' state
 * value is TRUE.
 */
#[Integration(
  id: 'integration_report_test_catch_all',
  label: new TranslatableMarkup('Catch-all test integration'),
  description: new TranslatableMarkup('Catch-all test integration description'),
)]
class CatchAllTestIntegration extends IntegrationBase implements ServerCallHandlerInterface {

  /**
   * Constructs the integration.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service, autowired by type.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list, autowired by type.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected StateInterface $state, protected ModuleExtensionList $moduleList) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function access(): bool {
    return $this->state->get('integration_report_test.catch_all', FALSE) === TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $script = Url::fromUri('base:' . $this->moduleList->getPath('integration_report_test') . '/js/catch-all.js')->toString();

    $integration->check('catch_all', 'Catch-all check')->browser($script);
  }

  /**
   * {@inheritdoc}
   */
  public function handleServerCall(string $check_id, ServerCallRequest $request): ServerCallResponse {
    if ($request->name === 'unknown') {
      throw new \InvalidArgumentException('The catch-all rejects this name.');
    }

    return ServerCallResponse::create(['check' => $check_id, 'name' => $request->name]);
  }

}
