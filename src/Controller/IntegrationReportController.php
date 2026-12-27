<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\FormattedDateDiff;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Runner\CheckRunnerInterface;
use Drupal\integration_report\ServerCall\ServerCallHandlerInterface;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for the integration report page and its check frames.
 */
class IntegrationReportController extends ControllerBase {

  /**
   * The postMessage type that the report page script accepts.
   */
  const MESSAGE_TYPE = 'IntegrationReportHandler';

  /**
   * Headers of the check frame responses.
   */
  const NO_CACHE_HEADERS = ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache', 'Expires' => '-1'];

  /**
   * Constructs the controller. ControllerBase::create() autowires it.
   *
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $integrationManager
   *   The integration plugin manager.
   * @param \Drupal\integration_report\Runner\CheckRunnerInterface $checkRunner
   *   The check runner.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \Drupal\Core\Access\CsrfTokenGenerator $csrfToken
   *   The CSRF token generator, for the server calls of browser checks.
   * @param \Drupal\integration_report\Storage\ResultStoreInterface $resultStore
   *   The store of the last scheduled result of each check.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter, for the time of the last scheduled run.
   */
  public function __construct(
    protected IntegrationPluginManagerInterface $integrationManager,
    protected CheckRunnerInterface $checkRunner,
    protected RendererInterface $renderer,
    protected CsrfTokenGenerator $csrfToken,
    protected ResultStoreInterface $resultStore,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * Builds the integration report page.
   *
   * Each accessible integration gets a group with a row per accessible check,
   * followed by its build() output. Each check row holds a frame that runs
   * the check: a server check's frame loads runCheck(), and a browser check's
   * sandboxed frame loads the browser page of BrowserCheckController. A
   * schedule-only check's frame loads only on "Run again", and its row shows
   * its last scheduled result until then.
   *
   * @return array<mixed>
   *   A render array with an 'integrations' child.
   */
  public function overview(): array {
    $build = [
      'integrations' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['integration-report'],
        ],
      ],
      '#attached' => [
        'library' => [
          'integration_report/integration_report',
        ],
      ],
      // The page holds the CSRF token of the viewer's session.
      '#cache' => ['max-age' => 0],
    ];

    $browser_checks = [];
    $last_results = $this->resultStore->getAll();

    foreach ($this->integrationManager->getIntegrations() as $id => $integration) {
      if (!$integration->access()) {
        continue;
      }

      $element = $this->buildIntegration($integration);

      try {
        $checks = $integration->getChecks();
      }
      catch (\Throwable $exception) {
        // A broken define() in 1 integration leaves the rest of the page
        // working.
        Error::logException($this->getLogger('integration_report'), $exception);
        $element['#status'] = 'fail';
        $element['#expanded'] = TRUE;
        $element['#message'] = $this->t('The checks of this integration could not be loaded. The site log has the details.');
        $build['integrations'][$id] = $element;
        continue;
      }

      foreach ($checks as $check) {
        if (!$check->access) {
          continue;
        }

        $key = $this->checkKey($integration, $check->id);
        // A page-only check's stored result predates the setting.
        $last_result = $check->runOn->onSchedule() ? ($last_results[$key] ?? NULL) : NULL;
        $element['#checks'][$check->id] = $this->buildCheck($integration, $check, $last_result);

        if ($check->browser !== NULL) {
          $browser_checks[$key] = [
            'serverCalls' => $check->browser->serverCallNames(),
            'anyServerCall' => $integration instanceof ServerCallHandlerInterface,
            'slowAfter' => $check->slowAfter,
          ];
        }
      }

      if ($element['#checks'] === []) {
        $element['#status'] = 'none';
      }

      $element['#content'] = $integration->build();
      $build['integrations'][$id] = $element;
    }

    if (Element::children($build['integrations']) === []) {
      $build['integrations']['empty'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('No integrations found.'),
      ];
    }

    if ($browser_checks !== []) {
      $build['#attached']['drupalSettings']['integrationReport'] = [
        'csrfToken' => $this->csrfToken->get(CsrfRequestHeaderAccessCheck::TOKEN_KEY),
        'browserChecks' => $browser_checks,
      ];
    }

    return $build;
  }

  /**
   * Runs a check and returns the page that posts its result.
   *
   * Only checks that the report page frames are served: an integration or a
   * check without access is denied, and so is a page of another site that opens
   * the URL.
   *
   * @param string $integration
   *   The integration plugin ID.
   * @param string $check
   *   The check ID.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the integration or the check has no access, or when another site
   *   sent the request.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the integration has no such check.
   */
  public function runCheck(string $integration, string $check, Request $request): Response {
    if ($this->isCrossSiteRequest($request)) {
      throw new AccessDeniedHttpException();
    }

    $plugin = $this->integrationManager->getIntegration($integration);

    if (!$plugin instanceof IntegrationInterface) {
      $this->getLogger('integration_report')->warning('Unable to find integration @id for a check.', ['@id' => $integration]);

      return new Response(sprintf('Unable to find integration %s.', Html::escape($integration)), 400, static::NO_CACHE_HEADERS);
    }

    if (!$plugin->access()) {
      throw new AccessDeniedHttpException();
    }

    $definition = $plugin->getCheck($check);

    // A browser check runs in its own frame, never on the site.
    if (!$definition instanceof CheckDefinition || $definition->isBrowser()) {
      throw new NotFoundHttpException();
    }

    if (!$definition->access) {
      throw new AccessDeniedHttpException();
    }

    return new Response($this->buildCheckPage($plugin, $this->checkRunner->run($definition)), 200, static::NO_CACHE_HEADERS);
  }

  /**
   * Returns whether a page of another site sent the request.
   *
   * A browser that sends no 'Sec-Fetch-Site' header, such as on a site without
   * HTTPS, passes.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   */
  protected function isCrossSiteRequest(Request $request): bool {
    if (in_array($request->headers->get('Sec-Fetch-Site', 'none'), ['none', 'same-origin'], TRUE)) {
      return FALSE;
    }

    // A check that redirects through another site, such as single sign-on,
    // returns to its frame as a cross-site request.
    return !in_array($request->headers->get('Sec-Fetch-Dest'), ['iframe', 'frame'], TRUE);
  }

  /**
   * Returns the key that ties a check's row, frame and result together.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param string $check_id
   *   The check ID.
   *
   * @return string
   *   The integration plugin ID and the check ID, joined by '/'.
   */
  protected function checkKey(IntegrationInterface $integration, string $check_id): string {
    return $integration->getPluginId() . '/' . $check_id;
  }

  /**
   * Builds the group of an integration, without its checks.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   *
   * @return array<mixed>
   *   A render array for the 'integration_report_integration' theme hook.
   */
  protected function buildIntegration(IntegrationInterface $integration): array {
    return [
      '#theme' => 'integration_report_integration',
      '#integration_id' => $integration->getPluginId(),
      '#label' => $integration->label(),
      '#summary' => $integration->getDescription(),
      '#region_id' => Html::getUniqueId('integration-report-' . $integration->getPluginId() . '-checks'),
      '#status' => 'pending',
      '#expanded' => FALSE,
      '#message' => NULL,
      '#checks' => [],
      '#content' => [],
    ];
  }

  /**
   * Builds the row of a check, with its frame and last scheduled result.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   * @param \Drupal\integration_report\Storage\StoredResult|null $last_result
   *   The result of the last scheduled run of the check, or NULL for none.
   *
   * @return array<mixed>
   *   A render array for the 'integration_report_check' theme hook.
   */
  protected function buildCheck(IntegrationInterface $integration, CheckDefinition $check, ?StoredResult $last_result): array {
    $key = $this->checkKey($integration, $check->id);
    $status = '';
    $status_text = '';

    if (!$check->runOn->onPage()) {
      $ran = $last_result instanceof StoredResult && $last_result->status !== ResultStatus::Skipped;
      $status = $ran ? $last_result->status->value : ResultStatus::Skipped->value;
      $status_text = $ran ? sprintf('%s (%dms)', $last_result->status->label(), $last_result->duration) : $this->t('Not run yet');
    }

    return [
      '#theme' => 'integration_report_check',
      '#check_key' => $key,
      '#label' => $check->label,
      '#summary' => $check->description,
      '#region_id' => Html::getUniqueId('integration-report-' . $integration->getPluginId() . '-' . $check->id . '-steps'),
      '#status' => $status,
      '#status_text' => $status_text,
      '#last_run' => $last_result instanceof StoredResult ? $this->buildLastRun($last_result) : NULL,
      '#last_run_status' => $last_result?->status->value ?? '',
      '#frame' => $this->buildCheckFrame($integration, $check),
    ];
  }

  /**
   * Builds the line about the last scheduled run of a check.
   *
   * @param \Drupal\integration_report\Storage\StoredResult $result
   *   The stored result.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The line, with every value escaped.
   */
  protected function buildLastRun(StoredResult $result): TranslatableMarkup {
    $time = $this->dateFormatter->formatTimeDiffSince($result->time, ['granularity' => 1]);

    $arguments = [
      '@status' => $result->status->label(),
      '@time' => $time instanceof FormattedDateDiff ? $time->getString() : $time,
      '@step' => $result->failedStep,
      '@message' => $result->message,
    ];

    if ($result->failedStep === '') {
      return $this->t('Last scheduled run: @status, @time ago.', $arguments);
    }

    if ($result->message === '') {
      return $this->t('Last scheduled run: @status, @time ago. @step failed.', $arguments);
    }

    return $this->t('Last scheduled run: @status, @time ago. @step: @message', $arguments);
  }

  /**
   * Builds the frame that runs a check.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   *
   * @return array<mixed>
   *   A render array.
   */
  protected function buildCheckFrame(IntegrationInterface $integration, CheckDefinition $check): array {
    $key = $this->checkKey($integration, $check->id);
    $parameters = ['integration' => $integration->getPluginId(), 'check' => $check->id];
    $url = Url::fromRoute($check->isBrowser() ? 'integration_report.browser' : 'integration_report.check', $parameters, [
      'absolute' => TRUE,
      'https' => $integration->usesHttps(),
    ]);

    // Without 'src' the frame stays empty until "Run again" copies 'data-src'.
    $iframe_attributes = [$check->runOn->onPage() ? 'src' : 'data-src' => $url->toString()];

    // Without 'allow-same-origin' the frame has an opaque origin, so the
    // browser check's script can't reach the report page or the session.
    if ($check->isBrowser()) {
      $iframe_attributes['sandbox'] = 'allow-scripts';
      $iframe_attributes['data-browser-check'] = $key;
    }

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['integration-report-debug-result'],
        // The JavaScript handler opens the frame output by this attribute.
        'data-debug-result' => $key,
      ],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'strong',
        '#value' => $this->t('Content debug for @integration: @check', [
          '@integration' => $integration->label(),
          '@check' => $check->label,
        ]),
        '#suffix' => '<br />',
      ],
      'iframe' => [
        '#type' => 'html_tag',
        '#tag' => 'iframe',
        '#value' => '',
        '#attributes' => $iframe_attributes,
      ],
    ];
  }

  /**
   * Builds the page that posts a check result to the parent window.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Result\CheckResult $result
   *   The check result.
   *
   * @return string
   *   The HTML page.
   */
  protected function buildCheckPage(IntegrationInterface $integration, CheckResult $result): string {
    $items = array_map($this->buildStepItem(...), $result->stepResults);
    $element = [
      '#theme' => 'item_list',
      '#items' => $items,
      '#title' => '',
      '#type' => 'ul',
      '#attributes' => [],
    ];

    $payload = [
      'type' => static::MESSAGE_TYPE,
      'id' => $this->checkKey($integration, $result->checkId),
      'status' => $result->status()->value,
      'message' => (string) $this->renderer->renderInIsolation($element),
      'time' => $result->time(),
    ];

    return '<!DOCTYPE html><head><script type="text/javascript">parent.postMessage(' . Json::encode($payload) . ', window.location.origin);</script></head><body></body></html>';
  }

  /**
   * Builds the list item of a step result.
   *
   * @param \Drupal\integration_report\Result\StepResult $result
   *   The step result.
   *
   * @return array<mixed>
   *   An item for the 'item_list' theme.
   */
  protected function buildStepItem(StepResult $result): array {
    $status = match ($result->status) {
      ResultStatus::Pass => $this->t('Passed'),
      ResultStatus::Skipped => $this->t('Skipped'),
      default => $this->t('Failed'),
    };

    $line = new FormattableMarkup('<span class="integration-report-step-status">@status</span> <span class="integration-report-step-label">@label</span> <span class="integration-report-step-time">(@time ms)</span>', [
      '@status' => $status,
      '@label' => $result->stepLabel,
      '@time' => $result->time,
    ]);

    // A string message is escaped; markup passes to the report page, which
    // filters it.
    if ($result->message !== NULL && (string) $result->message !== '') {
      $line = new FormattableMarkup('@line<div class="integration-report-step-message">@message</div>', [
        '@line' => $line,
        '@message' => $result->message,
      ]);
    }

    return [
      '#markup' => $line,
      '#wrapper_attributes' => [
        'class' => ['integration-report-step', 'integration-report-step-' . $result->status->value],
      ],
    ];
  }

}
