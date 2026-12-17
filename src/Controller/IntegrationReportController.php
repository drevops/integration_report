<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\integration_report\IntegrationReportInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\integration_report\IntegrationReportHelperTrait;
use Drupal\integration_report\IntegrationReportManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for integration report.
 */
class IntegrationReportController extends ControllerBase {

  use IntegrationReportHelperTrait;
  use StringTranslationTrait;

  /**
   * Headers of the callback and sandbox responses.
   */
  protected const NO_CACHE_HEADERS = [
    'Cache-Control' => 'no-cache',
    'Pragma' => 'no-cache',
    'Expires' => '-1',
  ];

  /**
   * Script that the sandbox page runs before the report script.
   *
   * It defines IntegrationReport.report(), which posts the report result to
   * the report page. The sandbox page allows this script by its SHA-256 hash,
   * so any change to it changes the Content-Security-Policy header.
   */
  protected const SANDBOX_BRIDGE = <<<'JS'
window.IntegrationReport = (() => {
  const start = Date.now();
  return {
    report(success, messages) {
      window.parent.postMessage({
        type: 'IntegrationReportSandbox',
        success: success === true,
        messages: Array.isArray(messages) ? messages.map(String) : [],
        time: Date.now() - start,
      }, '*');
    },
  };
})();
JS;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): IntegrationReportController {
    // @phpstan-ignore-next-line
    return new static(
      $container->get('integration_report.report_manager'),
      $container->get('renderer')
    );
  }

  /**
   * IntegrationReportController constructor.
   *
   * @param \Drupal\integration_report\IntegrationReportManagerInterface $reportManager
   *   The report manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   */
  public function __construct(
    protected IntegrationReportManagerInterface $reportManager,
    RendererInterface $renderer,
  ) {
    $this->renderer = $renderer;
  }

  /**
   * Builds the integration report table.
   *
   * Each accessible report gets a row. A report that uses a callback gets an
   * iframe below the table, which loads jsCallback() for the report. A report
   * with a 'js' script gets a sandboxed iframe, which loads jsSandbox(). The
   * statusPage() markup of each report goes below the table after
   * Xss::filterAdmin().
   *
   * @return array<mixed>
   *   A render array as expected by
   *   \Drupal\Core\Render\RendererInterface::render().
   *
   * @throws \ReflectionException
   */
  public function overview(): array {
    $table = [
      '#theme' => 'table',
      '#header' => ['', 'Status type', 'Result'],
      '#rows' => [],
      '#empty' => $this->t('No reports found.'),
      '#suffix' => '',
      '#attributes' => [
        'class' => [
          'integration-report-table',
        ],
      ],
      '#attached' => [
        'library' => [
          'integration_report/integration_report',
        ],
      ],
    ];

    $suffix = '';

    foreach ($this->reportManager->getReports() as $report) {
      $class_name = static::getShortClassName($report);

      if (!$report->access()) {
        continue;
      }

      foreach ($report->getLibraries() as $library) {
        $table['#attached']['library'][] = $library;
      }

      $suffix .= $this->buildFrames($report, $class_name);

      $output = $report->statusPage();

      // Report markup may include text from the checked service.
      if ($output !== '') {
        $suffix .= Xss::filterAdmin($output);
      }

      $table['#rows'][] = [
        'data' => [
          // Column 1: Throbber.
          [
            'data' => new FormattableMarkup('<div class="ajax-progress ajax-progress-throbber"><div class="throbber">&nbsp;</div></div>', []),
            'class' => ['status-report-icon'],
          ],
          // Column 2: Report name and description.
          [
            'data' => new FormattableMarkup('<strong>@name</strong><br />@description', [
              '@name' => $report->getName(),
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
        'data-status-result' => $class_name,
        // Every row starts in the amber 'warning' state.
        'class' => [
          'warning',
        ],
      ];
    }

    $table['#attached']['library'] = array_values(array_unique($table['#attached']['library']));

    // Every part is already escaped or filtered. Without the safe mark, the
    // renderer would strip the iframes.
    $table['#suffix'] = Markup::create($suffix);

    return $table;
  }

  /**
   * Returns the callback page that a report's iframe loads.
   *
   * The page runs a script that posts the report result to the parent window.
   * Only reports that the overview frames are served: a report whose access()
   * is FALSE is denied, and a report that does not use the callback is not
   * found.
   *
   * @param string $report_class
   *   The report class short name.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the report access() returns FALSE.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the report does not use the callback.
   */
  public function jsCallback(string $report_class, Request $request): Response {
    $report = $this->reportManager->findReport($report_class);

    if (!$report instanceof IntegrationReportInterface) {
      return $this->unknownReportResponse($report_class, 'JS callback');
    }

    if (!$report->access()) {
      throw new AccessDeniedHttpException();
    }

    if (!$report->isUseCallback()) {
      throw new NotFoundHttpException();
    }

    return new Response($report->menuCallback(), 200, static::NO_CACHE_HEADERS);
  }

  /**
   * Returns the sandbox page that runs a report's 'js' script.
   *
   * The Content-Security-Policy header sandboxes the page with only scripts
   * allowed, so the page has an opaque origin even outside the sandboxed
   * iframe. The script reports a result with IntegrationReport.report().
   *
   * @param string $report_class
   *   The report class short name.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the report access() returns FALSE.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the report has no 'js' script.
   */
  public function jsSandbox(string $report_class): Response {
    $report = $this->reportManager->findReport($report_class);

    if (!$report instanceof IntegrationReportInterface) {
      return $this->unknownReportResponse($report_class, 'JS sandbox');
    }

    if (!$report->access()) {
      throw new AccessDeniedHttpException();
    }

    $js = $report->getJs();

    if ($js === NULL || $js === '') {
      throw new NotFoundHttpException();
    }

    $content = sprintf('<!DOCTYPE html><html><head><meta charset="utf-8"><title>%s</title><script>%s</script><script src="%s"></script></head><body></body></html>', Html::escape((string) $report->getName()), static::SANDBOX_BRIDGE, Html::escape($js));

    return new Response($content, 200, static::NO_CACHE_HEADERS + ['Content-Security-Policy' => static::sandboxPolicy()]);
  }

  /**
   * Returns the Content-Security-Policy of the sandbox page.
   *
   * @return string
   *   The policy.
   */
  protected static function sandboxPolicy(): string {
    $bridge_hash = base64_encode(hash('sha256', static::SANDBOX_BRIDGE, TRUE));

    // Without 'allow-same-origin' the page gets an opaque origin, so the
    // report script can't read the site's cookies, storage or pages. Remote
    // hosts stay open, so a script can load the SDK it checks.
    return implode('; ', [
      'sandbox allow-scripts',
      "default-src 'none'",
      "script-src 'sha256-" . $bridge_hash . "' *",
      'connect-src *',
      'img-src * data:',
      "style-src * 'unsafe-inline'",
      'font-src * data:',
      "base-uri 'none'",
      "form-action 'none'",
      "frame-ancestors 'self'",
    ]);
  }

  /**
   * Builds the debug section with the callback and sandbox iframes.
   *
   * @param \Drupal\integration_report\IntegrationReportInterface $report
   *   The report.
   * @param string $class_name
   *   The report class short name.
   *
   * @return string
   *   The escaped markup, or an empty string when the report has no frame.
   */
  protected function buildFrames(IntegrationReportInterface $report, string $class_name): string {
    $frames = '';

    if ($report->isUseCallback()) {
      $url_attributes = [
        'absolute' => TRUE,
        'https' => $report->isSecureCallback(),
      ];
      $frames .= new FormattableMarkup('<iframe src="@url"></iframe>', [
        '@url' => Url::fromUserInput('/admin/reports/integrations/' . $class_name, $url_attributes)->toString(),
      ]);
    }

    $js = $report->getJs();

    if ($js !== NULL && $js !== '') {
      $frames .= new FormattableMarkup('<iframe sandbox="allow-scripts" data-report-sandbox="@class_name" src="@url"></iframe>', [
        '@class_name' => $class_name,
        '@url' => Url::fromUserInput('/admin/reports/integrations/' . $class_name . '/sandbox')->toString(),
      ]);
    }

    if ($frames === '') {
      return '';
    }

    return (string) new FormattableMarkup('<div class="integration-report-debug-result" data-debug-result="@class_name"><strong>Content debug for @report_name</strong><br/>@frames</div>', [
      '@class_name' => $class_name,
      '@report_name' => $report->getName(),
      '@frames' => Markup::create($frames),
    ]);
  }

  /**
   * Returns the response for a report class that is not registered.
   *
   * @param string $report_class
   *   The requested report class short name.
   * @param string $handler
   *   The name of the handler for the log message.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   A 400 response that escapes the class name.
   */
  protected function unknownReportResponse(string $report_class, string $handler): Response {
    $context = ['@class' => $report_class, '@handler' => $handler];
    $this->getLogger('integration_report')->warning('Unable to instantiate status class @class in @handler.', $context);

    return new Response(sprintf('Unable to instantiate status class %s in %s.', Html::escape($report_class), $handler), 400, static::NO_CACHE_HEADERS);
  }

}
