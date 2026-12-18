<?php

declare(strict_types=1);

namespace Drupal\integration_report\Report;

use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;

/**
 * The result of 1 check of a report, with the result of its integration.
 */
final readonly class ReportedCheck {

  /**
   * Constructs a ReportedCheck.
   *
   * @param \Drupal\integration_report\Result\IntegrationResult $integration
   *   The result of the integration that the check belongs to.
   * @param \Drupal\integration_report\Result\CheckResult $check
   *   The result of the check.
   */
  public function __construct(
    public IntegrationResult $integration,
    public CheckResult $check,
  ) {}

}
