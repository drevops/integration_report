<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\IntegrationReport;

use Drupal\Core\Render\Markup;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\IntegrationReport;
use Drupal\integration_report\IntegrationReportBase;

/**
 * Report whose output comes from the 'integration_report_test.payload' state.
 *
 * The state value is an array with these optional keys:
 * - 'access' (bool): the report access. Defaults to TRUE.
 * - 'library' (string): a library of the integration_report_test module.
 * - 'success' (bool): the callback result. Defaults to TRUE.
 * - 'messages' (string[]): callback messages, escaped by Twig.
 * - 'markup_messages' (string[]): callback messages passed as Markup.
 * - 'exception' (string): a message for an exception that callback() throws.
 * - 'build_markup' (string): the '#markup' of the build() render array.
 */
#[IntegrationReport(
  id: 'integration_report_test_payload',
  label: new TranslatableMarkup('Payload test report'),
  description: new TranslatableMarkup('Payload test report description'),
)]
class IntegrationReportTestPayload extends IntegrationReportBase {

  /**
   * Constructs the report.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service, autowired by type.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected StateInterface $state) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function access(): bool {
    return $this->payload()['access'] ?? TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    $library = $this->payload()['library'] ?? NULL;

    return $library ? ['integration_report_test/' . $library] : [];
  }

  /**
   * {@inheritdoc}
   */
  public function callback(): array {
    $payload = $this->payload();

    if (isset($payload['exception'])) {
      throw new \RuntimeException($payload['exception']);
    }

    $markup_messages = array_map(Markup::create(...), $payload['markup_messages'] ?? []);

    return [
      'success' => $payload['success'] ?? TRUE,
      'messages' => array_merge($payload['messages'] ?? [], $markup_messages),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $markup = $this->payload()['build_markup'] ?? '';

    return $markup === '' ? [] : ['#markup' => $markup];
  }

  /**
   * Returns the payload from state.
   *
   * @return array<string, mixed>
   *   The payload.
   */
  protected function payload(): array {
    return $this->state->get('integration_report_test.payload', []);
  }

}
