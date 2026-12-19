<?php

declare(strict_types=1);

namespace Drupal\integration_report\Result;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Status of a step, a check or an integration.
 *
 * A step is Pass, Fail or Skipped. A check or an integration is Pass, Slow or
 * Fail, or Skipped when it did not run. The cases are declared from best to
 * worst.
 */
enum ResultStatus: string {

  case Pass = 'pass';
  case Skipped = 'skipped';
  case Slow = 'slow';
  case Fail = 'fail';

  /**
   * Returns the worst of the given statuses.
   *
   * @param \Drupal\integration_report\Result\ResultStatus ...$statuses
   *   The statuses.
   *
   * @return \Drupal\integration_report\Result\ResultStatus
   *   The worst status, or Pass when none is given.
   */
  public static function worst(ResultStatus ...$statuses): ResultStatus {
    $worst = self::Pass;

    foreach ($statuses as $status) {
      if ($status->rank() > $worst->rank()) {
        $worst = $status;
      }
    }

    return $worst;
  }

  /**
   * Returns the position of the status, from 0 for the best.
   */
  public function rank(): int {
    return (int) array_search($this, self::cases(), TRUE);
  }

  /**
   * Returns the text of the status of a check on the admin pages.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Pass => new TranslatableMarkup('OK'),
      self::Slow => new TranslatableMarkup('SLOW'),
      self::Fail => new TranslatableMarkup('FAIL'),
      self::Skipped => new TranslatableMarkup('Not run'),
    };
  }

}
