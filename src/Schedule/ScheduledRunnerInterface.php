<?php

declare(strict_types=1);

namespace Drupal\integration_report\Schedule;

use Drupal\integration_report\Report\Report;

/**
 * Runs the server steps of the included checks and notifies on changes.
 */
interface ScheduledRunnerInterface {

  /**
   * Runs the included checks now.
   *
   * Runs the server steps of every included check whose integration and check
   * have access. A browser check does not run, and its result has no step
   * results. The run stores the result of each check that ran and notifies
   * when a check started failing or recovered.
   *
   * @return \Drupal\integration_report\Report\Report
   *   The report of the run.
   *
   * @throws \Drupal\integration_report\Schedule\RunInProgressException
   *   When another run holds the lock.
   *
   * @phpstan-impure
   */
  public function run(): Report;

  /**
   * Runs the included checks when the interval has passed since the last run.
   *
   * @return \Drupal\integration_report\Report\Report|null
   *   The report of the run, or NULL when scheduled runs are off, the
   *   interval has not passed or another run holds the lock.
   *
   * @phpstan-impure
   */
  public function runIfDue(): ?Report;

}
