<?php

declare(strict_types=1);

namespace Drupal\integration_report\Schedule;

use Drupal\integration_report\Definition\CheckDefinition;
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

  /**
   * Returns the seconds between scheduled runs.
   *
   * @return int
   *   The interval in seconds, or 0 when scheduled runs are off.
   */
  public function getInterval(): int;

  /**
   * Returns the time of the last run.
   *
   * @return int|null
   *   The Unix timestamp of the last scheduled or on-demand run, or NULL when
   *   no run has happened.
   *
   * @phpstan-impure
   */
  public function getLastRun(): ?int;

  /**
   * Returns the time from which the next scheduled run is due.
   *
   * Cron starts the run on its first invocation at or after this time.
   *
   * @return int|null
   *   The Unix timestamp of the last run plus the interval, the current
   *   request time when no run has happened, or NULL when scheduled runs are
   *   off.
   *
   * @phpstan-impure
   */
  public function getNextRun(): ?int;

  /**
   * Returns whether a run holds the lock.
   *
   * @phpstan-impure
   */
  public function isRunning(): bool;

  /**
   * Returns whether scheduled runs run a check, or why they don't.
   *
   * @param string $integration_id
   *   The integration plugin ID.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   *
   * @return \Drupal\integration_report\Schedule\CheckSchedule
   *   PageOnly when the check runs only on page load, NotSelected when the
   *   'include' setting leaves it out, NeedsBrowser for an included browser
   *   check, and Scheduled otherwise. Access is not checked.
   */
  public function getCheckSchedule(string $integration_id, CheckDefinition $check): CheckSchedule;

}
