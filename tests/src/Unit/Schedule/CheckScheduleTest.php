<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Schedule;

use Drupal\integration_report\Schedule\CheckSchedule;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests whether a check schedule runs the check, and its text.
 *
 * @covers \Drupal\integration_report\Schedule\CheckSchedule
 *
 * @group integration_report
 */
#[Group('integration_report')]
class CheckScheduleTest extends UnitTestCase {

  /**
   * Test runs() and label() of each case.
   *
   * @param \Drupal\integration_report\Schedule\CheckSchedule $schedule
   *   The case.
   * @param bool $runs
   *   Whether scheduled runs run the check.
   * @param string $label
   *   The expected text.
   */
  #[DataProvider('dataProviderCases')]
  public function testCases(CheckSchedule $schedule, bool $runs, string $label): void {
    $this->assertSame($runs, $schedule->runs());
    $this->assertSame($label, $schedule->label()->getUntranslatedString());
  }

  /**
   * Data provider for testCases().
   *
   * @return array<string, array{\Drupal\integration_report\Schedule\CheckSchedule, bool, string}>
   *   The case, whether it runs and its text.
   */
  public static function dataProviderCases(): array {
    return [
      'scheduled' => [CheckSchedule::Scheduled, TRUE, 'Yes'],
      'page only' => [CheckSchedule::PageOnly, FALSE, 'No, runs only on the report page'],
      'not selected' => [CheckSchedule::NotSelected, FALSE, 'No, not selected in the settings'],
      'needs browser' => [CheckSchedule::NeedsBrowser, FALSE, 'No, a browser check needs a browser'],
    ];
  }

}
