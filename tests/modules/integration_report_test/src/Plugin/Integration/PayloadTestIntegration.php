<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\Integration;

use Drupal\Core\Render\Markup;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;

/**
 * Integration whose checks come from the payload in state.
 *
 * It has 1 check, 'payload'. Each message becomes a passing step, and a last
 * 'result' step passes or fails as the payload says.
 *
 * The 'integration_report_test.payload' state value is an array with these
 * optional keys:
 * - 'access' (bool): the integration access. Defaults to TRUE.
 * - 'check_access' (bool): the access of the 'payload' check. Defaults to
 *   TRUE.
 * - 'library' (string): a library of the integration_report_test module.
 * - 'success' (bool): whether the 'result' step passes. Defaults to TRUE.
 * - 'messages' (string[]): step messages, escaped by Twig.
 * - 'markup_messages' (string[]): step messages passed as Markup.
 * - 'exception' (string): a message for an exception that the 'result' step
 *   throws.
 * - 'after_result' (string): the message of a passing 'after_result' step
 *   that runs after the 'result' step.
 * - 'build_markup' (string): the '#markup' of the build() render array.
 */
#[Integration(
  id: 'integration_report_test_payload',
  label: new TranslatableMarkup('Payload test integration'),
  description: new TranslatableMarkup('Payload test integration description'),
)]
class PayloadTestIntegration extends IntegrationBase {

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
  public function define(IntegrationBuilder $integration): void {
    $payload = $this->payload();
    $check = $integration->check('payload', 'Payload check')
      ->description('Payload check description')
      ->access($payload['check_access'] ?? TRUE);

    $messages = array_merge($payload['messages'] ?? [], array_map(Markup::create(...), $payload['markup_messages'] ?? []));

    foreach (array_values($messages) as $delta => $message) {
      $check->step(new CallbackStep('message_' . $delta, 'Message ' . $delta, static fn(): StepResult => StepResult::pass($message)));
    }

    $check->step(new CallbackStep('result', 'Result', static function () use ($payload): StepResult {
      if (isset($payload['exception'])) {
        throw new \RuntimeException($payload['exception']);
      }

      return ($payload['success'] ?? TRUE) ? StepResult::pass() : StepResult::fail('The payload failed the check.');
    }));

    if (isset($payload['after_result'])) {
      $message = $payload['after_result'];
      $check->step(new CallbackStep('after_result', 'After the result', static fn(): StepResult => StepResult::pass($message)));
    }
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
