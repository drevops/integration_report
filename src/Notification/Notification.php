<?php

declare(strict_types=1);

namespace Drupal\integration_report\Notification;

use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Report\ReportedCheck;
use Drupal\integration_report\Result\ResultStatus;

/**
 * The checks that changed in a run, for the notifiers to send.
 */
final readonly class Notification {

  /**
   * Constructs a Notification.
   *
   * @param \Drupal\integration_report\Report\Report $report
   *   The report of the run.
   * @param list<\Drupal\integration_report\Notification\CheckChange> $changes
   *   The checks that started failing or recovered, in report order.
   * @param bool $digest
   *   Whether the notification also lists the checks that are still failing.
   * @param list<string> $unknown
   *   The '{integration}/{check}' keys of the checks whose change is unknown,
   *   because their result could not be stored.
   */
  public function __construct(
    public Report $report,
    public array $changes,
    public bool $digest = FALSE,
    public array $unknown = [],
  ) {}

  /**
   * Returns the changes of 1 kind.
   *
   * @param \Drupal\integration_report\Notification\StatusChange $change
   *   The kind of change.
   *
   * @return list<\Drupal\integration_report\Notification\CheckChange>
   *   The changes, in report order.
   */
  public function changesOf(StatusChange $change): array {
    return array_values(array_filter($this->changes, static fn(CheckChange $check_change): bool => $check_change->change === $change));
  }

  /**
   * Returns the failing checks that did not change, for the digest.
   *
   * @return list<\Drupal\integration_report\Report\ReportedCheck>
   *   The checks, in report order, or an empty list without the digest.
   */
  public function stillFailing(): array {
    if (!$this->digest) {
      return [];
    }

    $excluded = array_fill_keys($this->unknown, TRUE);

    foreach ($this->changes as $check_change) {
      $excluded[$check_change->integration->integrationId . '/' . $check_change->check->checkId] = TRUE;
    }

    return array_values(array_filter($this->report->checks(), static fn(ReportedCheck $reported): bool => $reported->check->status() === ResultStatus::Fail && !isset($excluded[$reported->integration->integrationId . '/' . $reported->check->checkId])));
  }

}
