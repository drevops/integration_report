<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\RendererInterface;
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
   */
  public function __construct(
    protected IntegrationPluginManagerInterface $integrationManager,
    protected CheckRunnerInterface $checkRunner,
    protected RendererInterface $renderer,
    protected CsrfTokenGenerator $csrfToken,
  ) {}

  /**
   * Builds the integration report page.
   *
   * Each accessible integration gets a heading row and a row per accessible
   * check. Each check also gets a frame below the table: a server check's
   * frame loads runCheck(), and a browser check's sandboxed frame loads the
   * browser page of BrowserCheckController. The build() output of each
   * integration goes below the table.
   *
   * @return array<mixed>
   *   A render array with the 'table' and 'integrations' children.
   */
  public function overview(): array {
    $build = [
      'table' => [
        '#theme' => 'table',
        '#header' => ['', $this->t('Integration and check'), $this->t('Result')],
        '#rows' => [],
        '#empty' => $this->t('No integrations found.'),
        '#attributes' => [
          'class' => [
            'integration-report-table',
          ],
        ],
      ],
      'integrations' => [],
      '#attached' => [
        'library' => [
          'integration_report/integration_report',
        ],
      ],
      // The page holds the CSRF token of the viewer's session.
      '#cache' => ['max-age' => 0],
    ];

    $browser_checks = [];

    foreach ($this->integrationManager->getIntegrations() as $id => $integration) {
      if (!$integration->access()) {
        continue;
      }

      $build['table']['#rows'][] = $this->buildIntegrationRow($integration);

      try {
        $checks = $integration->getChecks();
      }
      catch (\Throwable $exception) {
        // A broken define() in 1 integration leaves the rest of the page
        // working.
        Error::logException($this->getLogger('integration_report'), $exception);
        $build['table']['#rows'][] = $this->buildMessageRow($this->t('The checks of this integration could not be loaded. The site log has the details.'));
        continue;
      }

      foreach ($checks as $check) {
        if (!$check->access) {
          continue;
        }

        $build['table']['#rows'][] = $this->buildCheckRow($integration, $check);
        $build['integrations'][$id]['checks'][$check->id] = $this->buildCheckFrame($integration, $check);

        if ($check->browser !== NULL) {
          $browser_checks[$this->checkKey($integration, $check->id)] = [
            'serverCalls' => $check->browser->serverCallNames(),
            'anyServerCall' => $integration instanceof ServerCallHandlerInterface,
            'slowAfter' => $check->slowAfter,
          ];
        }
      }

      $build['integrations'][$id]['content'] = $integration->build();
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
   * check without access is denied.
   *
   * @param string $integration
   *   The integration plugin ID.
   * @param string $check
   *   The check ID.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the integration or the check has no access.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the integration has no such check.
   */
  public function runCheck(string $integration, string $check): Response {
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
   * Builds the heading row of an integration.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   *
   * @return array<mixed>
   *   The table row.
   */
  protected function buildIntegrationRow(IntegrationInterface $integration): array {
    return [
      'data' => [
        [
          'data' => new FormattableMarkup('<strong>@name</strong><br />@description', [
            '@name' => $integration->label(),
            '@description' => $integration->getDescription(),
          ]),
          'colspan' => 3,
        ],
      ],
      'class' => ['integration-report-integration'],
      'data-integration' => $integration->getPluginId(),
    ];
  }

  /**
   * Builds a row that spans the table with a message.
   *
   * @param \Drupal\Component\Render\MarkupInterface|string $message
   *   The message.
   *
   * @return array<mixed>
   *   The table row.
   */
  protected function buildMessageRow(MarkupInterface|string $message): array {
    return [
      'data' => [
        [
          'data' => $message,
          'colspan' => 3,
        ],
      ],
      'class' => ['integration-report-message', 'error'],
    ];
  }

  /**
   * Builds the table row of a check.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   *
   * @return array<mixed>
   *   The table row.
   */
  protected function buildCheckRow(IntegrationInterface $integration, CheckDefinition $check): array {
    return [
      'data' => [
        // Column 1: Throbber.
        [
          'data' => new FormattableMarkup('<div class="ajax-progress ajax-progress-throbber"><div class="throbber">&nbsp;</div></div>', []),
          'class' => ['status-report-icon'],
        ],
        // Column 2: Check name and description.
        [
          'data' => new FormattableMarkup('<strong>@name</strong><br />@description', [
            '@name' => $check->label,
            '@description' => $check->description,
          ]),
          'class' => ['status-report-message'],
        ],
        // Column 3: Response area.
        [
          'data' => $this->t('Loading...'),
          'class' => ['status-report-response'],
        ],
      ],
      // The JavaScript handler finds the row by this attribute.
      'data-status-result' => $this->checkKey($integration, $check->id),
      // Every row starts in the amber 'warning' state.
      'class' => [
        'warning',
      ],
    ];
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

    $iframe_attributes = ['src' => $url->toString()];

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

    $line = new FormattableMarkup('<span class="integration-report-step-status">@status</span> @label (@time ms)', [
      '@status' => $status,
      '@label' => $result->stepLabel,
      '@time' => $result->time,
    ]);

    // A string message is escaped; markup passes to the report page, which
    // filters it.
    if ($result->message !== NULL && (string) $result->message !== '') {
      $line = new FormattableMarkup('@line: @message', ['@line' => $line, '@message' => $result->message]);
    }

    return [
      '#markup' => $line,
      '#wrapper_attributes' => [
        'class' => ['integration-report-step', 'integration-report-step-' . $result->status->value],
      ],
    ];
  }

}
