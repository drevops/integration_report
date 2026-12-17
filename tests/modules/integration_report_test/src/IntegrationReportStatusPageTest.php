<?php

declare(strict_types=1);

namespace Drupal\integration_report_test;

use Drupal\integration_report\IntegrationReportBase;

/**
 * Report whose statusPage() returns script payloads next to safe markup.
 */
class IntegrationReportStatusPageTest extends IntegrationReportBase {

  /**
   * {@inheritdoc}
   */
  public function info(): array {
    return [
      'name' => 'Status page test report',
      'description' => 'Status page test report description',
      'use_callback' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function callback(): array {
    return [
      'success' => TRUE,
      'messages' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function statusPage(): string {
    return '<div class="status-page-test-safe">Safe <strong>status</strong> markup</div>'
      . '<script>window.statusPageXss = true;</script>'
      . '<img src="/status-page-test.png" onerror="window.statusPageXss = true">'
      . '<a href="javascript:window.statusPageXss = true">Status page test link</a>';
  }

}
