<?php

declare(strict_types=1);

namespace Drupal\integration_report\Schedule;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Whether scheduled runs run a check, and the reason when they don't.
 *
 * Returned by ScheduledRunnerInterface::getCheckSchedule(). The access of the
 * integration and the check is left to the caller.
 */
enum CheckSchedule: string {

  case Scheduled = 'scheduled';
  case PageOnly = 'page_only';
  case NotSelected = 'not_selected';
  case NeedsBrowser = 'needs_browser';

  /**
   * Returns whether scheduled runs run the steps of the check.
   */
  public function runs(): bool {
    return $this === self::Scheduled;
  }

  /**
   * Returns the text of the schedule of a check on the admin pages.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Scheduled => new TranslatableMarkup('Yes'),
      self::PageOnly => new TranslatableMarkup('No, runs only on the report page'),
      self::NotSelected => new TranslatableMarkup('No, not selected in the settings'),
      self::NeedsBrowser => new TranslatableMarkup('No, a browser check needs a browser'),
    };
  }

}
