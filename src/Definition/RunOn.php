<?php

declare(strict_types=1);

namespace Drupal\integration_report\Definition;

/**
 * When a check runs: on report page load, on the schedule, or both.
 *
 * Set with \Drupal\integration_report\Builder\CheckBuilder::runOn(). The
 * report page's "Run again" button runs a check in every mode.
 */
enum RunOn: string {

  case Both = 'both';
  case Page = 'page';
  case Schedule = 'schedule';

  /**
   * Returns whether the report page runs the check when it loads.
   */
  public function onPage(): bool {
    return $this !== self::Schedule;
  }

  /**
   * Returns whether scheduled runs run the check.
   */
  public function onSchedule(): bool {
    return $this !== self::Page;
  }

}
