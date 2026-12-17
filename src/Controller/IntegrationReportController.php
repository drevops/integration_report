<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\IntegrationReportInterface;
use Drupal\integration_report\IntegrationReportPluginManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for integration report.
 */
class IntegrationReportController extends ControllerBase {

  /**
   * The postMessage type that the report page script accepts.
   */
  const MESSAGE_TYPE = 'IntegrationReportHandler';

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    // @phpstan-ignore-next-line
    return new static(
      $container->get('plugin.manager.integration_report'),
      $container->get('renderer')
    );
  }

  /**
   * IntegrationReportController constructor.
   *
   * @param \Drupal\integration_report\IntegrationReportPluginManagerInterface $reportManager
   *   The report plugin manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   */
  public function __construct(
    protected IntegrationReportPluginManagerInterface $reportManager,
    protected RendererInterface $renderer,
  ) {}

  /**
   * Builds the integration report page.
   *
   * Each accessible report gets a row. A report that uses a callback also
   * gets an iframe below the table, which loads jsCallback() for the report.
   * The build() output of each report goes below the table.
   *
   * @return array<mixed>
   *   A render array with the 'table' and 'reports' children.
   */
  public function overview(): array {
    $build = [
      'table' => [
        '#theme' => 'table',
        '#header' => ['', 'Status type', 'Result'],
        '#rows' => [],
        '#empty' => $this->t('No reports found.'),
        '#attributes' => [
          'class' => [
            'integration-report-table',
          ],
        ],
      ],
      'reports' => [],
      '#attached' => [
        'library' => [
          'integration_report/integration_report',
        ],
      ],
    ];

    foreach ($this->reportManager->getReports() as $id => $report) {
      if (!$report->access()) {
        continue;
      }

      foreach ($report->getLibraries() as $library) {
        $build['#attached']['library'][] = $library;
      }

      if ($report->usesCallback()) {
        $build['reports'][$id]['debug'] = $this->buildDebug($report);
      }

      $build['reports'][$id]['content'] = $report->build();

      $build['table']['#rows'][] = $this->buildRow($report);
    }

    $build['#attached']['library'] = array_values(array_unique($build['#attached']['library']));

    return $build;
  }

  /**
   * Returns the callback page that a report's iframe loads.
   *
   * The page runs a script that posts the report result to the parent window.
   * Only reports that the overview frames are served: a report whose access()
   * is FALSE is denied, and a report that does not use the callback is not
   * found.
   *
   * @param string $report_id
   *   The report plugin ID.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the report access() returns FALSE.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the report does not use the callback.
   */
  public function jsCallback(string $report_id): Response {
    $report = $this->reportManager->getReport($report_id);
    $headers = ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache', 'Expires' => '-1'];

    if (!$report instanceof IntegrationReportInterface) {
      $this->getLogger('integration_report')->warning('Unable to find report @id in JS callback.', ['@id' => $report_id]);

      return new Response(sprintf('Unable to find report %s in JS callback.', Html::escape($report_id)), 400, $headers);
    }

    if (!$report->access()) {
      throw new AccessDeniedHttpException();
    }

    if (!$report->usesCallback()) {
      throw new NotFoundHttpException();
    }

    return new Response($this->buildCallbackPage($report), 200, $headers);
  }

  /**
   * Builds the table row of a report.
   *
   * @param \Drupal\integration_report\IntegrationReportInterface $report
   *   The report.
   *
   * @return array<mixed>
   *   The table row.
   */
  protected function buildRow(IntegrationReportInterface $report): array {
    return [
      'data' => [
        // Column 1: Throbber.
        [
          'data' => new FormattableMarkup('<div class="ajax-progress ajax-progress-throbber"><div class="throbber">&nbsp;</div></div>', []),
          'class' => ['status-report-icon'],
        ],
        // Column 2: Report name and description.
        [
          'data' => new FormattableMarkup('<strong>@name</strong><br />@description', [
            '@name' => $report->label(),
            '@description' => $report->getDescription(),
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
      'data-status-result' => $report->getPluginId(),
      // Every row starts in the amber 'warning' state.
      'class' => [
        'warning',
      ],
    ];
  }

  /**
   * Builds the debug iframe that runs the report callback.
   *
   * @param \Drupal\integration_report\IntegrationReportInterface $report
   *   The report.
   *
   * @return array<mixed>
   *   A render array.
   */
  protected function buildDebug(IntegrationReportInterface $report): array {
    $url = Url::fromRoute('integration_report.js_callback', ['report_id' => $report->getPluginId()], [
      'absolute' => TRUE,
      'https' => $report->isSecureCallback(),
    ]);

    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => ['integration-report-debug-result'],
        // The JavaScript handler opens the debug output by this attribute.
        'data-debug-result' => $report->getPluginId(),
      ],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'strong',
        '#value' => $this->t('Content debug for @name', ['@name' => $report->label()]),
        '#suffix' => '<br />',
      ],
      'iframe' => [
        '#type' => 'html_tag',
        '#tag' => 'iframe',
        '#value' => '',
        '#attributes' => [
          'src' => $url->toString(),
        ],
      ],
    ];
  }

  /**
   * Builds the page that posts the report result to the parent window.
   *
   * @param \Drupal\integration_report\IntegrationReportInterface $report
   *   The report.
   *
   * @return string
   *   The HTML page.
   */
  protected function buildCallbackPage(IntegrationReportInterface $report): string {
    $start = hrtime(TRUE);

    try {
      $result = $report->callback();
    }
    catch (\Throwable $exception) {
      // The exception text can hold credentials or response data, so it goes
      // to the log and the page gets a generic message.
      Error::logException($this->getLogger('integration_report'), $exception);
      $result = [
        'success' => FALSE,
        'messages' => [$this->t('The check threw an exception. The site log has the details.')],
      ];
    }

    $time = (int) round((hrtime(TRUE) - $start) / 1e6);
    $messages = is_array($result['messages'] ?? NULL) ? $result['messages'] : [];
    $message = '';

    if ($messages !== []) {
      $element = [
        '#theme' => 'item_list',
        '#items' => $messages,
        '#title' => '',
        '#type' => 'ul',
        '#attributes' => [],
      ];
      $message = (string) $this->renderer->renderInIsolation($element);
    }

    $payload = [
      'type' => static::MESSAGE_TYPE,
      'id' => $report->getPluginId(),
      'success' => (bool) ($result['success'] ?? FALSE),
      'message' => $message,
      'time' => $time,
    ];

    return '<!DOCTYPE html><head><script type="text/javascript">parent.postMessage(' . Json::encode($payload) . ', window.location.origin);</script></head><body></body></html>';
  }

}
