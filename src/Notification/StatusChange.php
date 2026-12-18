<?php

declare(strict_types=1);

namespace Drupal\integration_report\Notification;

use Drupal\integration_report\Result\ResultStatus;

/**
 * A change of a check between 2 runs: it started failing, or it recovered.
 */
enum StatusChange: string {

  case Failed = 'failed';
  case Recovered = 'recovered';

  /**
   * Returns the change from the previous status to the current one.
   *
   * Pass and Slow both count as passing. A check without a previous status
   * counts as passing before, so a check that fails on its first run has
   * started failing.
   *
   * @param \Drupal\integration_report\Result\ResultStatus|null $previous
   *   The status of the previous run, or NULL when there was none.
   * @param \Drupal\integration_report\Result\ResultStatus $current
   *   The status of the current run.
   *
   * @return self|null
   *   The change, or NULL when the check did not run or did not change.
   */
  public static function between(?ResultStatus $previous, ResultStatus $current): ?self {
    if ($current === ResultStatus::Skipped) {
      return NULL;
    }

    $was_failing = $previous === ResultStatus::Fail;
    $is_failing = $current === ResultStatus::Fail;

    if ($was_failing === $is_failing) {
      return NULL;
    }

    return $is_failing ? self::Failed : self::Recovered;
  }

}
