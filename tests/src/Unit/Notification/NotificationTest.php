<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Notification;

use Drupal\integration_report\Notification\CheckChange;
use Drupal\integration_report\Notification\Notification;
use Drupal\integration_report\Notification\StatusChange;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Report\ReportedCheck;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the report, the status change and the notification.
 *
 * @covers \Drupal\integration_report\Notification\StatusChange
 * @covers \Drupal\integration_report\Notification\CheckChange
 * @covers \Drupal\integration_report\Notification\Notification
 * @covers \Drupal\integration_report\Report\Report
 * @covers \Drupal\integration_report\Report\ReportedCheck
 *
 * @group integration_report
 */
#[Group('integration_report')]
class NotificationTest extends UnitTestCase {

  /**
   * Test the change between the previous and the current status.
   *
   * @param \Drupal\integration_report\Result\ResultStatus|null $previous
   *   The previous status.
   * @param \Drupal\integration_report\Result\ResultStatus $current
   *   The current status.
   * @param \Drupal\integration_report\Notification\StatusChange|null $expected
   *   The expected change.
   */
  #[DataProvider('dataProviderBetween')]
  public function testBetween(?ResultStatus $previous, ResultStatus $current, ?StatusChange $expected): void {
    $this->assertSame($expected, StatusChange::between($previous, $current));
  }

  /**
   * Data provider for testBetween().
   *
   * @return array<string, array{\Drupal\integration_report\Result\ResultStatus|null, \Drupal\integration_report\Result\ResultStatus, \Drupal\integration_report\Notification\StatusChange|null}>
   *   The previous status, the current status and the expected change.
   */
  public static function dataProviderBetween(): array {
    return [
      'first run passes' => [NULL, ResultStatus::Pass, NULL],
      'first run slow' => [NULL, ResultStatus::Slow, NULL],
      'first run fails' => [NULL, ResultStatus::Fail, StatusChange::Failed],
      'first run not run' => [NULL, ResultStatus::Skipped, NULL],
      'pass to fail' => [ResultStatus::Pass, ResultStatus::Fail, StatusChange::Failed],
      'slow to fail' => [ResultStatus::Slow, ResultStatus::Fail, StatusChange::Failed],
      'fail to pass' => [ResultStatus::Fail, ResultStatus::Pass, StatusChange::Recovered],
      'fail to slow' => [ResultStatus::Fail, ResultStatus::Slow, StatusChange::Recovered],
      'fail stays' => [ResultStatus::Fail, ResultStatus::Fail, NULL],
      'pass stays' => [ResultStatus::Pass, ResultStatus::Pass, NULL],
      'pass to slow' => [ResultStatus::Pass, ResultStatus::Slow, NULL],
      'slow to pass' => [ResultStatus::Slow, ResultStatus::Pass, NULL],
      'fail then not run' => [ResultStatus::Fail, ResultStatus::Skipped, NULL],
      'skipped to fail' => [ResultStatus::Skipped, ResultStatus::Fail, StatusChange::Failed],
    ];
  }

  /**
   * Test that a report lists its checks with their integrations, in order.
   */
  public function testReportChecks(): void {
    $api = $this->check('api', TRUE);
    $webhooks = $this->check('webhooks', FALSE);
    $login = $this->check('login', TRUE);
    $stripe = new IntegrationResult('stripe', [$api, $webhooks]);
    $sso = new IntegrationResult('sso', [$login]);

    $report = new Report(1000, [$stripe, $sso]);

    $this->assertSame(1000, $report->time);
    $this->assertSame([$stripe, $sso], $report->integrationResults);
    $this->assertEquals([new ReportedCheck($stripe, $api), new ReportedCheck($stripe, $webhooks), new ReportedCheck($sso, $login)], $report->checks());
    $this->assertSame([], (new Report(1000, []))->checks());
  }

  /**
   * Test the changes of a kind and the checks still failing.
   */
  public function testNotification(): void {
    $api = $this->check('api', FALSE);
    $webhooks = $this->check('webhooks', TRUE);
    $checkout = $this->check('checkout', FALSE);
    $login = $this->check('login', FALSE);
    $not_run = new CheckResult('browser', [], 100);
    $stripe = new IntegrationResult('stripe', [$api, $webhooks, $checkout, $not_run]);
    // The same check ID in another integration is a different check.
    $sso = new IntegrationResult('sso', [$login, $this->check('api', FALSE)]);
    $report = new Report(1000, [$stripe, $sso]);

    $failed = new CheckChange($stripe, $api, StatusChange::Failed);
    $recovered = new CheckChange($stripe, $webhooks, StatusChange::Recovered);
    $failed_login = new CheckChange($sso, $login, StatusChange::Failed);

    $notification = new Notification($report, [$failed, $recovered, $failed_login]);
    $this->assertFalse($notification->digest);
    $this->assertSame([$failed, $failed_login], $notification->changesOf(StatusChange::Failed));
    $this->assertSame([$recovered], $notification->changesOf(StatusChange::Recovered));
    $this->assertSame([], $notification->stillFailing(), 'Without the digest nothing is still failing.');

    $digest = new Notification($report, [$failed, $recovered, $failed_login], TRUE);
    $this->assertSame(['stripe/checkout', 'sso/api'], array_map(static fn(ReportedCheck $reported): string => $reported->integration->integrationId . '/' . $reported->check->checkId, $digest->stillFailing()));

    $unknown = new Notification($report, [$failed, $recovered, $failed_login], TRUE, ['stripe/checkout']);
    $this->assertSame(['sso/api'], array_map(static fn(ReportedCheck $reported): string => $reported->integration->integrationId . '/' . $reported->check->checkId, $unknown->stillFailing()), 'A check whose change is unknown is not still failing.');

    $this->assertSame([], (new Notification($report, [$recovered]))->changesOf(StatusChange::Failed));
  }

  /**
   * Test that a change gives the failed step of its check.
   */
  public function testCheckChangeFailedStep(): void {
    $integration = new IntegrationResult('stripe', []);
    $failing = $this->check('api', FALSE);

    $this->assertSame($failing->stepResults[0], (new CheckChange($integration, $failing, StatusChange::Failed))->failedStep());
    $this->assertNull((new CheckChange($integration, $this->check('api', TRUE), StatusChange::Recovered))->failedStep());
  }

  /**
   * Creates the result of a check with 1 step.
   */
  protected function check(string $id, bool $passed): CheckResult {
    $step = $passed ? StepResult::pass() : StepResult::fail('Broken.');

    return new CheckResult($id, [$step->forStep('step', 'Step', 1)], 100);
  }

}
