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
   * Each accessible report gets a row. A report that uses a callback also
   * gets an iframe below the table, which loads jsCallback() for the report.
   * The statusPage() markup of each report goes below the table after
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

      // The report script goes in the table suffix, between the Drupal
      // settings and library scripts and the page footer.
      if ($report->getJs()) {
        $script = [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#value' => '',
          '#attributes' => [
            'type' => 'text/javascript',
            'src' => $report->getJs(),
          ],
        ];
        $suffix .= static::render($script);
      }

      // Each callback runs in an iframe below the table.
      if ($report->isUseCallback()) {
        $url_attributes = [
          'absolute' => TRUE,
          'https' => $report->isSecureCallback(),
        ];
        $iframe_url = Url::fromUserInput('/admin/reports/integrations/' . $class_name, $url_attributes);
        $suffix .= new FormattableMarkup('<div class="integration-report-debug-result" data-debug-result="@class_name"><strong>Content debug for @report_name</strong><br/><iframe src="@iframe_url"></iframe></div>', [
          '@class_name' => $class_name,
          '@report_name' => $report->getName(),
          '@iframe_url' => $iframe_url->toString(),
        ]);
      }

      $output = $report->statusPage();

      // The output can carry text from the checked service, so it is
      // filtered. The script tag and iframe above are built here and are not.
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

    // Each part is escaped or filtered above. Marking the suffix safe stops
    // the renderer from filtering it again, which would strip the script tags.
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
    $headers = ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache', 'Expires' => '-1'];

    if (!$report instanceof IntegrationReportInterface) {
      $this->getLogger('integration_report')->warning('Unable to instantiate status class @class in JS callback.', ['@class' => $report_class]);

      return new Response(sprintf('Unable to instantiate status class %s in JS callback.', Html::escape($report_class)), 400, $headers);
    }

    if (!$report->access()) {
      throw new AccessDeniedHttpException();
    }

    if (!$report->isUseCallback()) {
      throw new NotFoundHttpException();
    }

    return new Response($report->menuCallback(), 200, $headers);
  }

}
