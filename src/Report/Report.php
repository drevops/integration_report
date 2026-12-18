<?php

declare(strict_types=1);

namespace Drupal\integration_report\Report;

/**
 * The results of 1 run over the integrations and their checks.
 *
 * The notification email and the Drush command both show a report.
 */
final readonly class Report {

  /**
   * Constructs a Report.
   *
   * @param int $time
   *   The Unix timestamp of the run.
   * @param list<\Drupal\integration_report\Result\IntegrationResult> $integrationResults
   *   The result of every integration that the run covered, in display order.
   */
  public function __construct(
    public int $time,
    public array $integrationResults,
  ) {}

  /**
   * Returns every check of the report with its integration, in order.
   *
   * @return list<\Drupal\integration_report\Report\ReportedCheck>
   *   The checks.
   */
  public function checks(): array {
    $checks = [];

    foreach ($this->integrationResults as $integration_result) {
      foreach ($integration_result->checkResults as $check_result) {
        $checks[] = new ReportedCheck($integration_result, $check_result);
      }
    }

    return $checks;
  }

}
