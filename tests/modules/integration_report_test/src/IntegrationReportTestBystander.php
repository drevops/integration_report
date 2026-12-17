<?php

declare(strict_types=1);

namespace Drupal\integration_report_test;

use Drupal\integration_report\IntegrationReportBase;

/**
 * Report without a callback, so its row waits for a result that never comes.
 */
class IntegrationReportTestBystander extends IntegrationReportBase {

  /**
   * {@inheritdoc}
   */
  public function info(): array {
    return [
      'name' => 'Bystander test report',
      'description' => 'Bystander test report description',
      'use_callback' => FALSE,
    ];
  }

}
