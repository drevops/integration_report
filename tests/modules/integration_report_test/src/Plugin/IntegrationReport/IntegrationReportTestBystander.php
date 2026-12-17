<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\IntegrationReport;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\IntegrationReport;
use Drupal\integration_report\IntegrationReportBase;

/**
 * Report without a callback, so its row waits for a result that never comes.
 */
#[IntegrationReport(
  id: 'integration_report_test_bystander',
  label: new TranslatableMarkup('Bystander test report'),
  description: new TranslatableMarkup('Bystander test report description'),
  useCallback: FALSE,
)]
class IntegrationReportTestBystander extends IntegrationReportBase {

}
