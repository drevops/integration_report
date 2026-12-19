<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\Integration;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\Definition\RunOn;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report_test\PayloadBrowserData;

/**
 * Integration whose checks come from the payload in state.
 *
 * It has a server check, 'payload'. Each message becomes a passing step, and a
 * last 'result' step passes or fails as the payload says. With a 'browser'
 * script it also has a browser check, 'browser', with the server calls 'echo'
 * 'throw' and 'bad_utf8'.
 *
 * The 'integration_report_test.payload' state value is an array with these
 * optional keys:
 * - 'access' (bool): the integration access. Defaults to TRUE.
 * - 'check_access' (bool): the access of the 'payload' check. Defaults to
 *   TRUE.
 * - 'run_on' (string): when the 'payload' check runs: 'both', 'page' or
 *   'schedule'. Defaults to 'both'.
 * - 'browser' (string): a script in the module's 'js' directory that the
 *   'browser' check runs.
 * - 'browser_page' (string): 'minimal' or 'anonymous'. Defaults to
 *   'minimal'.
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
    return $this->payload()['access'] ?? TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $payload = $this->payload();
    $check = $integration->check('payload', 'Payload check')
      ->description('Payload check description')
      ->access($payload['check_access'] ?? TRUE)
      ->runOn(RunOn::from($payload['run_on'] ?? 'both'));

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

    if (isset($payload['browser'])) {
      $script = Url::fromUri('base:' . $this->moduleList->getPath('integration_report_test') . '/js/' . $payload['browser'])->toString();

      $integration->check('browser', 'Browser check')
        ->browser($script)
        ->page(BrowserPage::from($payload['browser_page'] ?? 'minimal'))
        ->data(new PayloadBrowserData('from-php'))
        ->serverCall('echo', static fn(ServerCallRequest $request): ServerCallResponse => ServerCallResponse::create(['echo' => $request->payload()]))
        ->serverCall('throw', static fn(): ServerCallResponse => throw new \RuntimeException('Secret token abc123 rejected.'))
        ->serverCall('bad_utf8', static fn(): ServerCallResponse => ServerCallResponse::create(['value' => "\xB1"]));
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
