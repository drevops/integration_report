<?php

/**
 * @file
 * Api documentation for Integration Report module.
 */

declare(strict_types=1);

use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Notification\Notification;
use Drupal\integration_report\Notification\NotifierInterface;
use Drupal\integration_report\Notification\StatusChange;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report\Step\CertificateExpiryStep;
use Drupal\integration_report\Step\HttpStatusStep;
use Drupal\integration_report\Step\ResponseContainsStep;
use Drupal\integration_report\Step\StepContext;
use GuzzleHttp\ClientInterface;

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter the integration plugin definitions.
 *
 * @param array<string, array<string, mixed>> $definitions
 *   The definitions, keyed by plugin ID. Each definition holds the properties
 *   of the Integration attribute, plus 'class' and 'provider'.
 *
 * @see \Drupal\integration_report\Attribute\Integration
 */
function hook_integration_report_info_alter(array &$definitions): void {
  // Hide an integration of another module.
  unset($definitions['other_module_integration']);

  // Move an integration to the top of the report page.
  if (isset($definitions['example_module_payments'])) {
    $definitions['example_module_payments']['weight'] = -10;
  }
}

/**
 * @} End of "addtogroup hooks".
 */

/**
 * Integration plugin example: 1 outside system and its checks.
 *
 * Place the class in the Plugin\Integration namespace of a module, in
 * src/Plugin/Integration/. The plugin manager finds it by the Integration
 * attribute, so the class needs no service definition.
 *
 * The attribute takes these properties:
 * - id: (required) The plugin ID. It appears in the check URLs.
 * - label: (required) The name of the integration on the report page.
 * - description: The text under the name.
 * - weight: The order on the report page. Lower weights come first; equal
 *   weights sort by label. Defaults to 0.
 * - https: Whether the check frame URLs use HTTPS. NULL uses the protocol of
 *   the report page. Defaults to NULL.
 * - deriver: A deriver class that makes several integrations from 1 class.
 *
 * The constructor of the base class takes the 3 plugin arguments. Add
 * services after them, and the create() factory of the base class autowires
 * them by type.
 *
 * @codeCoverageIgnore
 */
#[Integration(
  id: 'example_module_payments',
  label: new TranslatableMarkup('Payments provider'),
  description: new TranslatableMarkup('Checks the payments API.'),
  weight: 0,
  https: TRUE,
)]
// phpcs:ignore Squiz.Classes.ClassFileName.NoMatch
class IntegrationReportExamplePaymentsIntegration extends IntegrationBase {

  /**
   * Whether the integration is available in this environment.
   *
   * Optional. Defaults to TRUE. If FALSE, the report page leaves the
   * integration out and its check URLs return 403.
   */
  public function access(): bool {
    return TRUE;
  }

  /**
   * Defines the checks of the integration.
   *
   * Required. Each check is a row on the report page and runs its steps in
   * order. After a step fails, the remaining steps of the check are skipped.
   */
  public function define(IntegrationBuilder $integration): void {
    // A check made of shipped step classes.
    $integration->check('api', $this->t('Payments API'))
      ->description($this->t('The API answers and serves its status page.'))
      ->step(new HttpStatusStep('reachable', $this->t('API answers'), 'https://api.example.com/health'))
      ->step(new ResponseContainsStep('status', $this->t('Status page reports no incidents'), 'https://status.example.com', 'All systems operational'))
      // A passing check that takes 2 seconds or more shows as slow.
      ->slowAfter(2000);

    // A check of its own for the certificate, so a certificate that expires
    // soon doesn't skip the API steps above.
    $integration->check('certificate', $this->t('API certificate'))
      ->step(new CertificateExpiryStep('expiry', $this->t('Certificate is valid for 30 days or more'), host: 'api.example.com', days: 30));

    // A check with a custom step that reads the result of the step before it.
    $integration->check('auth', $this->t('API key'))
      ->step(new HttpStatusStep('balance', $this->t('Balance endpoint accepts the key'), 'https://api.example.com/balance'))
      ->step(new CallbackStep('currency', $this->t('Balance is in the site currency'), $this->checkCurrency(...)))
      // Run this check only where the key is configured.
      ->access(Settings::get('example_module_api_key') !== NULL);

    // A browser check: its script runs in a sandboxed frame of the report
    // page and reports its steps with IntegrationReport.step(). The script
    // asks the site to run the 'verify' server call.
    $integration->check('checkout', $this->t('Checkout widget'))
      ->browser('https://cdn.example.com/checkout-check.js')
      ->page(BrowserPage::Minimal)
      ->serverCall('verify', $this->verifyToken(...));
  }

  /**
   * Checks a token that the checkout widget created in the browser.
   *
   * The payload comes from the browser script, so the handler validates it.
   * Everything in the answer reaches the script, so it holds no secrets.
   */
  protected function verifyToken(ServerCallRequest $request): ServerCallResponse {
    $token = $request->getString('token');

    return ServerCallResponse::create(['valid' => $token !== NULL && str_starts_with($token, 'tok_')]);
  }

  /**
   * Passes when the balance from the 'balance' step is in euros.
   *
   * A step returns StepResult::pass(), StepResult::fail() or
   * StepResult::skipped(). A plain string message is escaped on the report
   * page; markup is filtered. An exception thrown here is logged, and the
   * step shows a generic failure.
   */
  protected function checkCurrency(StepContext $context): StepResult {
    $body = $context->value('balance')?->getBody();

    // Decoding a large body can use up the memory of the whole run.
    if ($body?->getSize() > 100000) {
      return StepResult::fail($this->t('The balance answer is too large.'));
    }

    $data = json_decode((string) $body, TRUE);

    if (($data['currency'] ?? NULL) !== 'EUR') {
      return StepResult::fail($this->t('The balance is not in euros.'));
    }

    return StepResult::pass($this->t('The balance is in euros.'));
  }

  /**
   * Content to show below the checks of the integration.
   *
   * Optional, not required for most integrations. The renderer filters
   * '#markup' with Xss::filterAdmin(). Scripts go in a browser check.
   *
   * @return array
   *   A render array, or an empty array for none.
   */
  public function build(): array {
    return [
      '#markup' => '<div class="extra-status-markup">Optional footer markup</div>',
    ];
  }

}

/**
 * Notifier example: sends the checks that changed to another channel.
 *
 * A scheduled run calls every service tagged 'integration_report.notifier'
 * after a run in which a check started failing or recovered. Register the
 * class in the services.yml file of a module:
 *
 * @code
 * services:
 *   example_module.chat_notifier:
 *     class: Drupal\example_module\ChatNotifier
 *     autowire: true
 *     tags:
 *       - { name: integration_report.notifier }
 * @endcode
 *
 * An exception from notify() goes to the site log, and the other notifiers
 * still run.
 *
 * @codeCoverageIgnore
 */
// phpcs:ignore Squiz.Classes.ClassFileName.NoMatch
class IntegrationReportExampleChatNotifier implements NotifierInterface {

  /**
   * Constructs the notifier.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client that posts to the chat channel.
   */
  public function __construct(
    protected ClientInterface $httpClient,
  ) {}

  /**
   * Posts 1 line per change to a chat channel.
   */
  public function notify(Notification $notification): void {
    foreach ($notification->changes as $change) {
      $state = $change->change === StatusChange::Failed ? 'started failing' : 'recovered';
      $text = sprintf('%s: %s %s', $change->integration->label, $change->check->label, $state);
      $failed_step = $change->failedStep();

      if ($failed_step instanceof StepResult) {
        $text .= ': ' . $failed_step->plainMessage();
      }

      $this->httpClient->request('POST', 'https://chat.example.com/hooks/integrations', ['json' => ['text' => $text]]);
    }
  }

}
