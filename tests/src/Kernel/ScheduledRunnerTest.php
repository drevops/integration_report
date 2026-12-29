<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Kernel;

use Drupal\Core\Http\ClientFactory;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Report\ReportedCheck;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Runner\CheckRunnerInterface;
use Drupal\integration_report\Schedule\CheckSchedule;
use Drupal\integration_report\Schedule\RunInProgressException;
use Drupal\integration_report\Schedule\ScheduledRunner;
use Drupal\integration_report\Schedule\ScheduledRunnerInterface;
use Drupal\integration_report\Storage\ResultStore;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use Drupal\KernelTests\KernelTestBase;
use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests scheduled runs: the checks they run, the stored results and changes.
 *
 * @coversDefaultClass \Drupal\integration_report\Schedule\ScheduledRunner
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class ScheduledRunnerTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'integration_report', 'integration_report_test'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['system', 'integration_report']);
    $this->config('system.site')->set('name', 'Test site')->set('mail', 'site@example.com')->save();
    $this->config('integration_report.settings')->set('recipients', ['ops@example.com'])->save();
  }

  /**
   * Test that the services and their autowire aliases resolve.
   */
  public function testServices(): void {
    $runner = $this->container->get('integration_report.scheduled_runner');
    $this->assertSame(ScheduledRunner::class, $runner::class);
    $this->assertSame($runner, $this->container->get(ScheduledRunnerInterface::class));

    $store = $this->container->get('integration_report.result_store');
    $this->assertSame(ResultStore::class, $store::class);
    $this->assertSame($store, $this->container->get(ResultStoreInterface::class));
  }

  /**
   * Test that a run covers the accessible checks and leaves out browser steps.
   */
  public function testRunBuildsReport(): void {
    $this->setPayload(['browser' => 'marker.js', 'messages' => ['First message']]);

    $report = $this->runner()->run();

    $this->assertSame([
      'integration_report_test_bystander/bystander' => 'fail',
      'integration_report_test_payload/payload' => 'pass',
      'integration_report_test_payload/browser' => 'skipped',
    ], $this->statuses($report));

    $this->assertSame('Bystander test integration', (string) $report->integrationResults[0]->label);
    $this->assertSame('Bystander check', (string) $report->integrationResults[0]->checkResults[0]->label);
    $this->assertSame(['message_0', 'result'], array_map(static fn(StepResult $step_result): string => $step_result->stepId, $report->integrationResults[1]->checkResults[0]->stepResults));
    $this->assertFalse($report->integrationResults[1]->checkResults[1]->ran(), 'The browser check did not run.');
    $this->assertSame($this->container->get('datetime.time')->getRequestTime(), $report->time);
  }

  /**
   * Test that a run stores the result of each check that ran, with its time.
   */
  public function testRunStoresResults(): void {
    $this->setPayload(['browser' => 'marker.js']);

    $report = $this->runner()->run();

    $stored = $this->store()->getAll();
    $this->assertSame(['integration_report_test_bystander/bystander', 'integration_report_test_payload/payload'], array_keys($stored));

    $bystander = $this->store()->get('integration_report_test_bystander', 'bystander');
    $this->assertNotNull($bystander);
    $this->assertSame(ResultStatus::Fail, $bystander->status);
    $this->assertSame($report->time, $bystander->time);
    $this->assertSame('Always fails', $bystander->failedStep);
    $this->assertSame('The bystander check failed.', $bystander->message);

    $payload = $this->store()->get('integration_report_test_payload', 'payload');
    $this->assertNotNull($payload);
    $this->assertSame(ResultStatus::Pass, $payload->status);
    $this->assertSame('', $payload->failedStep);

    $this->assertNull($this->store()->get('integration_report_test_payload', 'browser'), 'A browser check stores no result.');
    $this->assertSame($report->time, $this->container->get('state')->get(ScheduledRunner::LAST_RUN_KEY));
  }

  /**
   * Test that a step exception is stored with the generic message only.
   */
  public function testRunStoresGenericExceptionMessage(): void {
    $this->setPayload(['exception' => 'Secret token abc123 rejected.']);

    $this->runner()->run();

    $payload = $this->store()->get('integration_report_test_payload', 'payload');
    $this->assertNotNull($payload);
    $this->assertSame(ResultStatus::Fail, $payload->status);
    $this->assertSame('The step threw an exception. The site log has the details.', $payload->message);
  }

  /**
   * Test which checks the 'include' setting lets a run cover.
   *
   * @param list<string> $include
   *   The 'include' setting.
   * @param list<string> $expected
   *   The expected '{integration}/{check}' keys of the report.
   */
  #[DataProvider('dataProviderInclude')]
  public function testInclude(array $include, array $expected): void {
    $this->setPayload(['browser' => 'marker.js']);
    $this->config('integration_report.settings')->set('include', $include)->save();

    $this->assertSame($expected, array_keys($this->statuses($this->runner()->run())));
  }

  /**
   * Data provider for testInclude().
   *
   * @return array<string, array{list<string>, list<string>}>
   *   The 'include' setting and the expected check keys.
   */
  public static function dataProviderInclude(): array {
    return [
      'empty includes all' => [[], ['integration_report_test_bystander/bystander', 'integration_report_test_payload/payload', 'integration_report_test_payload/browser']],
      'integration' => [['integration_report_test_payload'], ['integration_report_test_payload/payload', 'integration_report_test_payload/browser']],
      'check' => [['integration_report_test_payload/payload'], ['integration_report_test_payload/payload']],
      'integration and check' => [['integration_report_test_bystander', 'integration_report_test_payload/browser'], ['integration_report_test_bystander/bystander', 'integration_report_test_payload/browser']],
      'unknown IDs' => [['missing', 'integration_report_test_payload/missing'], []],
      'access is still required' => [['integration_report_test_catch_all'], []],
    ];
  }

  /**
   * Test that a run leaves out a page-only check and runs the others.
   *
   * @param string $run_on
   *   When the payload check runs.
   * @param array<string, string> $expected
   *   The expected statuses of the report, keyed by '{integration}/{check}'.
   */
  #[DataProvider('dataProviderRunOn')]
  public function testRunOn(string $run_on, array $expected): void {
    $this->store()->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Fail, 1000));
    $this->setPayload(['run_on' => $run_on]);
    $this->config('integration_report.settings')->set('include', $run_on === 'page' ? ['integration_report_test_payload/payload'] : [])->save();

    $this->assertSame($expected, $this->statuses($this->runner()->run()));

    $stored = $this->store()->get('integration_report_test_payload', 'payload');
    $this->assertNotNull($stored);
    $this->assertSame(isset($expected['integration_report_test_payload/payload']) ? ResultStatus::Pass : ResultStatus::Fail, $stored->status, 'Only a check that ran replaces its stored result.');
  }

  /**
   * Data provider for testRunOn().
   *
   * @return array<string, array{string, array<string, string>}>
   *   When the payload check runs, and the expected statuses.
   */
  public static function dataProviderRunOn(): array {
    return [
      'both' => ['both', ['integration_report_test_bystander/bystander' => 'fail', 'integration_report_test_payload/payload' => 'pass']],
      'schedule' => ['schedule', ['integration_report_test_bystander/bystander' => 'fail', 'integration_report_test_payload/payload' => 'pass']],
      'page, even when included' => ['page', []],
    ];
  }

  /**
   * Test that a run leaves out an integration or a check without access.
   */
  public function testAccess(): void {
    $this->setPayload(['check_access' => FALSE]);
    $this->assertSame(['integration_report_test_bystander/bystander'], array_keys($this->statuses($this->runner()->run())));

    $this->setPayload(['access' => FALSE]);
    $this->assertSame(['integration_report_test_bystander/bystander'], array_keys($this->statuses($this->runner()->run())));

    $this->container->get('state')->set('integration_report_test.catch_all', TRUE);
    $report = $this->runner()->run();
    $this->assertSame(['integration_report_test_bystander/bystander' => 'fail', 'integration_report_test_catch_all/catch_all' => 'skipped'], $this->statuses($report));
  }

  /**
   * Test that notifications go out when a check fails or recovers, only then.
   */
  public function testNotifiesOnChangesOnly(): void {
    $this->config('integration_report.settings')->set('include', ['integration_report_test_payload'])->save();

    // A passing first run is no change.
    $this->runner()->run();
    $this->assertSame([], $this->notifications());
    $this->assertCount(0, $this->getMails());

    $this->setPayload(['success' => FALSE]);
    $this->runner()->run();
    $this->assertSame([['integration_report_test_payload/payload:failed']], $this->notifications());
    $this->assertStringNotContainsString('Still failing', $this->getMails()[0]['body'], 'The digest leaves out a check whose result was not stored.');
    $this->assertCount(1, $this->getMails());

    // The check keeps failing, so nothing goes out.
    $this->runner()->run();
    $this->runner()->run();
    $this->assertCount(1, $this->notifications());
    $this->assertCount(1, $this->getMails());

    $this->setPayload(['success' => TRUE]);
    $this->runner()->run();
    $this->assertSame([['integration_report_test_payload/payload:failed'], ['integration_report_test_payload/payload:recovered']], $this->notifications());
    $this->assertCount(2, $this->getMails());

    $this->runner()->run();
    $this->assertCount(2, $this->notifications());
  }

  /**
   * Test that a check failing on its first run notifies, in 1 email per run.
   */
  public function testFirstRunFailureNotifies(): void {
    $this->setPayload(['success' => FALSE]);

    $this->runner()->run();

    $this->assertSame([['integration_report_test_bystander/bystander:failed', 'integration_report_test_payload/payload:failed']], $this->notifications());

    $mails = $this->getMails();
    $this->assertCount(1, $mails);
    $this->assertSame('ops@example.com', $mails[0]['to']);
    $this->assertSame('integration_report_notification', $mails[0]['id']);
    $this->assertSame('Test site: 2 integration checks started failing', $mails[0]['subject']);
    $this->assertStringContainsString('Bystander test integration: Bystander check. Failed step: Always fails. The bystander check failed.', $this->normalize($mails[0]['body']));
    $this->assertStringContainsString('Payload test integration: Payload check. Failed step: Result. The payload failed the check.', $this->normalize($mails[0]['body']));
  }

  /**
   * Test that the digest lists the other checks that are still failing.
   */
  public function testDigest(): void {
    $this->config('integration_report.settings')->set('digest', TRUE)->save();

    $this->runner()->run();
    $this->assertStringNotContainsString('Still failing', $this->getMails()[0]['body'], 'A check that just failed is not listed twice.');

    $this->setPayload(['success' => FALSE]);
    $this->runner()->run();

    $body = $this->normalize($this->getMails()[1]['body']);
    $this->assertMatchesRegularExpression('/Started failing:.*Payload test integration: Payload check.*Still failing:.*Bystander test integration: Bystander check/', $body);
  }

  /**
   * Test that a failing notifier leaves the other notifiers and results intact.
   */
  public function testFailingNotifier(): void {
    $this->container->get('state')->set('integration_report_test.notifier_throws', TRUE);

    $this->runner()->run();

    $this->assertCount(1, $this->notifications());
    $this->assertCount(1, $this->getMails(), 'The email notifier ran after the recording notifier threw.');
    $this->assertNotNull($this->store()->get('integration_report_test_bystander', 'bystander'));
  }

  /**
   * Test that a run does not start while another run holds the lock.
   */
  public function testRunWhileLocked(): void {
    $this->lockHeldElsewhere();

    try {
      $this->runner()->run();
      $this->fail('The run started while the lock was held.');
    }
    catch (RunInProgressException $exception) {
      $this->assertSame('Another run of the integration checks is in progress.', $exception->getMessage());
    }

    $this->assertSame([], $this->store()->getAll());
    $this->assertNull($this->runner()->runIfDue(), 'runIfDue() returns NULL while locked.');
  }

  /**
   * Test that a run that loses its lock stores and sends nothing.
   *
   * @param int $acquired
   *   How many times the run gets the lock before another run holds it.
   */
  #[DataProvider('dataProviderLockLost')]
  public function testLockLost(int $acquired): void {
    $calls = 0;
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturnCallback(static function () use (&$calls, $acquired): bool {
      return ++$calls <= $acquired;
    });
    $this->config('integration_report.settings')->set('interval', 60)->save();
    $this->container->set('lock', $lock);

    $this->assertNull($this->runner()->runIfDue());
    $this->assertSame($acquired + 1, $calls);
    $this->assertSame([], $this->store()->getAll());
    $this->assertSame([], $this->notifications());
  }

  /**
   * Data provider for testLockLost().
   *
   * @return array<string, array{int}>
   *   How many times the run gets the lock.
   */
  public static function dataProviderLockLost(): array {
    return [
      'before the second check' => [2],
      'during the last check' => [3],
    ];
  }

  /**
   * Test that a run finished by another request is not repeated.
   */
  public function testRunIfDueAfterOtherRun(): void {
    $this->config('integration_report.settings')->set('interval', 3600)->save();
    $request_time = $this->container->get('datetime.time')->getRequestTime();
    $this->assertNull($this->container->get('state')->get(ScheduledRunner::LAST_RUN_KEY));

    // Another request writes to the storage, not to the state of this request.
    $this->container->get('keyvalue')->get('state')->set(ScheduledRunner::LAST_RUN_KEY, $request_time);
    $this->assertNull($this->container->get('state')->get(ScheduledRunner::LAST_RUN_KEY));

    $this->assertNull($this->runner()->runIfDue());
    $this->assertSame([], $this->store()->getAll());
  }

  /**
   * Test that a result that can't be stored leaves the others intact.
   */
  public function testFailingStore(): void {
    $this->setPayload(['success' => FALSE]);
    $stored = [];
    $this->config('integration_report.settings')->set('digest', TRUE)->save();
    $store = $this->createMock(ResultStoreInterface::class);
    $store->method('set')->willReturnCallback(static function (string $integration_id) use (&$stored): void {
      if ($integration_id === 'integration_report_test_bystander') {
        throw new \RuntimeException('The value is too large.');
      }

      $stored[] = $integration_id;
    });
    $this->container->set('integration_report.result_store', $store);

    try {
      $this->runner()->run();
      $this->fail('The run did not throw.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('The value is too large.', $exception->getMessage());
    }

    $this->assertSame(['integration_report_test_payload'], $stored);
    $this->assertSame([['integration_report_test_payload/payload:failed']], $this->notifications());
    $this->assertStringNotContainsString('Still failing', $this->getMails()[0]['body'], 'The digest leaves out a check whose result was not stored.');
  }

  /**
   * Test that the report of a run holds no step values.
   */
  public function testReportHoldsNoValues(): void {
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->method('run')->willReturnCallback(static fn(CheckDefinition $check): CheckResult => new CheckResult($check->id, [StepResult::pass('Fine.', 'large body')->forStep('a', 'A', 1)], 100));
    $this->container->set('integration_report.check_runner', $runner);

    $checks = $this->runner()->run()->checks();

    $this->assertCount(2, $checks);

    foreach ($checks as $reported) {
      $this->assertNull($reported->check->stepResults[0]->value);
    }
  }

  /**
   * Test that the lock is released after a run, also when the run throws.
   */
  public function testLockReleased(): void {
    $released = [];
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(TRUE);
    $lock->method('release')->willReturnCallback(static function (string $name) use (&$released): void {
      $released[] = $name;
    });
    $this->container->set('lock', $lock);

    $store = $this->createMock(ResultStoreInterface::class);
    $store->method('set')->willThrowException(new \RuntimeException('The store is down.'));
    $this->container->set('integration_report.result_store', $store);

    try {
      $this->runner()->run();
      $this->fail('The run did not throw.');
    }
    catch (\RuntimeException $exception) {
      $this->assertSame('The store is down.', $exception->getMessage());
    }

    $this->assertSame([ScheduledRunner::LOCK_NAME], $released);
  }

  /**
   * Test that runIfDue() runs only after the interval has passed.
   */
  public function testRunIfDue(): void {
    $state = $this->container->get('state');
    $request_time = $this->container->get('datetime.time')->getRequestTime();

    $this->assertNull($this->runner()->runIfDue(), 'Scheduled runs are off by default.');
    $this->assertNull($state->get(ScheduledRunner::LAST_RUN_KEY));

    $this->config('integration_report.settings')->set('interval', 3600)->save();
    $this->assertInstanceOf(Report::class, $this->runner()->runIfDue(), 'The first run is due.');
    $this->assertNull($this->runner()->runIfDue(), 'The next run waits for the interval.');

    $state->set(ScheduledRunner::LAST_RUN_KEY, $request_time - 3599);
    $this->assertNull($this->runner()->runIfDue());

    $state->set(ScheduledRunner::LAST_RUN_KEY, $request_time - 3600);
    $this->assertInstanceOf(Report::class, $this->runner()->runIfDue());
  }

  /**
   * Test the interval, the last run and the next run.
   *
   * @param mixed $interval
   *   The 'interval' setting.
   * @param mixed $last_run
   *   The last run state value, in seconds before the request time, or a
   *   value that is not an integer.
   * @param int $expected_interval
   *   The expected interval.
   * @param int|null $expected_last_run
   *   The expected last run, in seconds before the request time, or NULL.
   * @param int|null $expected_next_run
   *   The expected next run, in seconds after the request time, or NULL.
   */
  #[DataProvider('dataProviderScheduleTimes')]
  public function testScheduleTimes(mixed $interval, mixed $last_run, int $expected_interval, ?int $expected_last_run, ?int $expected_next_run): void {
    $request_time = $this->container->get('datetime.time')->getRequestTime();
    $this->config('integration_report.settings')->set('interval', $interval)->save();
    $this->container->get('state')->set(ScheduledRunner::LAST_RUN_KEY, is_int($last_run) ? $request_time - $last_run : $last_run);

    $this->assertSame($expected_interval, $this->runner()->getInterval());
    $this->assertSame($expected_last_run === NULL ? NULL : $request_time - $expected_last_run, $this->runner()->getLastRun());
    $this->assertSame($expected_next_run === NULL ? NULL : $request_time + $expected_next_run, $this->runner()->getNextRun());
  }

  /**
   * Data provider for testScheduleTimes().
   *
   * @return array<string, array{mixed, mixed, int, int|null, int|null}>
   *   The interval and last run, and the expected interval, last run and next
   *   run.
   */
  public static function dataProviderScheduleTimes(): array {
    return [
      'off, never run' => [0, NULL, 0, NULL, NULL],
      'off, has run' => [0, 600, 0, 600, NULL],
      'negative interval is off' => [-60, NULL, 0, NULL, NULL],
      'on, never run is due now' => [3600, NULL, 3600, NULL, 0],
      'on, invalid last run is due now' => [3600, 'yesterday', 3600, NULL, 0],
      'on, not yet due' => [3600, 600, 3600, 600, 3000],
      'on, overdue' => [3600, 7200, 3600, 7200, -3600],
    ];
  }

  /**
   * Test that isRunning() follows the lock of the runs.
   *
   * @param bool $available
   *   Whether the lock backend reports the lock as available.
   */
  #[DataProvider('dataProviderIsRunning')]
  public function testIsRunning(bool $available): void {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->expects($this->once())->method('lockMayBeAvailable')->with(ScheduledRunner::LOCK_NAME)->willReturn($available);
    $this->container->set('lock', $lock);

    $this->assertSame(!$available, $this->runner()->isRunning());
  }

  /**
   * Data provider for testIsRunning().
   *
   * @return array<string, array{bool}>
   *   Whether the lock is available.
   */
  public static function dataProviderIsRunning(): array {
    return [
      'lock available' => [TRUE],
      'lock held' => [FALSE],
    ];
  }

  /**
   * Test whether scheduled runs run a check, and why not.
   *
   * @param array<string, mixed> $payload
   *   The payload of the payload test integration.
   * @param list<string> $include
   *   The 'include' setting.
   * @param string $check_id
   *   The ID of the check of the payload test integration.
   * @param \Drupal\integration_report\Schedule\CheckSchedule $expected
   *   The expected schedule.
   */
  #[DataProvider('dataProviderCheckSchedule')]
  public function testCheckSchedule(array $payload, array $include, string $check_id, CheckSchedule $expected): void {
    $this->setPayload($payload);
    $this->config('integration_report.settings')->set('include', $include)->save();
    $check = $this->container->get(IntegrationPluginManagerInterface::class)->getIntegration('integration_report_test_payload')?->getCheck($check_id);
    $this->assertInstanceOf(CheckDefinition::class, $check);

    $this->assertSame($expected, $this->runner()->getCheckSchedule('integration_report_test_payload', $check));
  }

  /**
   * Data provider for testCheckSchedule().
   *
   * @return array<string, array{array<string, mixed>, list<string>, string, \Drupal\integration_report\Schedule\CheckSchedule}>
   *   The payload, the 'include' setting, the check ID and the expected
   *   schedule.
   */
  public static function dataProviderCheckSchedule(): array {
    return [
      'both, all included' => [[], [], 'payload', CheckSchedule::Scheduled],
      'schedule only' => [['run_on' => 'schedule'], [], 'payload', CheckSchedule::Scheduled],
      'integration included' => [[], ['integration_report_test_payload'], 'payload', CheckSchedule::Scheduled],
      'check included' => [[], ['integration_report_test_payload/payload'], 'payload', CheckSchedule::Scheduled],
      'other check included' => [[], ['integration_report_test_bystander'], 'payload', CheckSchedule::NotSelected],
      'page only' => [['run_on' => 'page'], [], 'payload', CheckSchedule::PageOnly],
      'page only wins over not selected' => [['run_on' => 'page'], ['integration_report_test_bystander'], 'payload', CheckSchedule::PageOnly],
      'browser check' => [['browser' => 'marker.js'], [], 'browser', CheckSchedule::NeedsBrowser],
      'browser check not selected' => [['browser' => 'marker.js'], ['integration_report_test_payload/payload'], 'browser', CheckSchedule::NotSelected],
    ];
  }

  /**
   * Test that cron runs the checks when they are due.
   */
  public function testCron(): void {
    $this->container->get('module_handler')->invoke('integration_report', 'cron');
    $this->assertSame([], $this->store()->getAll(), 'Cron runs nothing while scheduled runs are off.');

    $this->config('integration_report.settings')->set('interval', 60)->save();
    $this->container->get('module_handler')->invoke('integration_report', 'cron');

    $this->assertCount(2, $this->store()->getAll());
    $this->assertCount(1, $this->getMails());
  }

  /**
   * Test that the step time limit reaches the HTTP client of the steps.
   *
   * @param mixed $setting
   *   The 'step_timeout' setting.
   * @param int $expected
   *   The expected timeout of the client.
   */
  #[DataProvider('dataProviderStepTimeout')]
  public function testStepTimeout(mixed $setting, int $expected): void {
    $this->config('integration_report.settings')->set('step_timeout', $setting)->save();

    $factory = $this->createMock(ClientFactory::class);
    $factory->expects($this->once())->method('fromOptions')->with(['timeout' => $expected, 'connect_timeout' => $expected])->willReturn(new Client());
    $this->container->set('http_client_factory', $factory);

    $this->runner()->run();
  }

  /**
   * Data provider for testStepTimeout().
   *
   * @return array<string, array{mixed, int}>
   *   The 'step_timeout' setting and the expected client timeout.
   */
  public static function dataProviderStepTimeout(): array {
    return [
      'setting' => [3, 3],
      'missing' => [NULL, ScheduledRunner::DEFAULT_STEP_TIMEOUT],
    ];
  }

  /**
   * Test that uninstalling the module removes the stored results and state.
   */
  public function testUninstall(): void {
    $this->runner()->run();
    $this->assertNotSame([], $this->container->get('keyvalue')->get(ResultStore::COLLECTION)->getAll());

    $this->container->get('module_installer')->uninstall(['integration_report']);

    $this->assertSame([], \Drupal::keyValue(ResultStore::COLLECTION)->getAll());
    $this->assertNull(\Drupal::state()->get(ScheduledRunner::LAST_RUN_KEY));
  }

  /**
   * Test that the post-update function installs the settings once.
   */
  public function testPostUpdateInstallsSettings(): void {
    $this->container->get('module_handler')->loadInclude('integration_report', 'php', 'integration_report.post_update');

    $this->config('integration_report.settings')->delete();
    integration_report_post_update_install_settings();
    $this->assertSame(['interval' => 0, 'include' => [], 'step_timeout' => 10, 'recipients' => [], 'digest' => FALSE], $this->settingsData());

    $this->config('integration_report.settings')->set('interval', 60)->save();
    integration_report_post_update_install_settings();
    $this->assertSame(60, $this->settingsData()['interval'], 'Existing settings stay.');
  }

  /**
   * Returns the scheduled runner.
   */
  protected function runner(): ScheduledRunnerInterface {
    return $this->container->get(ScheduledRunnerInterface::class);
  }

  /**
   * Returns the result store.
   */
  protected function store(): ResultStoreInterface {
    return $this->container->get(ResultStoreInterface::class);
  }

  /**
   * Sets the payload of the payload test integration.
   *
   * @param array<string, mixed> $payload
   *   The payload.
   */
  protected function setPayload(array $payload): void {
    $this->container->get('state')->set('integration_report_test.payload', $payload);
  }

  /**
   * Returns the notifications that the recording notifier received.
   *
   * @return list<list<string>>
   *   The changes of each notification.
   */
  protected function notifications(): array {
    return $this->container->get('state')->get('integration_report_test.notifications', []);
  }

  /**
   * Returns the status of each check of a report.
   *
   * @param \Drupal\integration_report\Report\Report $report
   *   The report.
   *
   * @return array<string, string>
   *   The status values, keyed by '{integration}/{check}'.
   */
  protected function statuses(Report $report): array {
    $statuses = [];

    foreach ($report->checks() as $reported) {
      $statuses[$this->key($reported)] = $reported->check->status()->value;
    }

    return $statuses;
  }

  /**
   * Returns the '{integration}/{check}' key of a reported check.
   */
  protected function key(ReportedCheck $reported): string {
    return $reported->integration->integrationId . '/' . $reported->check->checkId;
  }

  /**
   * Replaces the lock backend with one whose lock another run holds.
   */
  protected function lockHeldElsewhere(): void {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(FALSE);
    $lock->expects($this->never())->method('release');
    $this->config('integration_report.settings')->set('interval', 60)->save();
    $this->container->set('lock', $lock);
  }

  /**
   * Returns the stored settings without the core keys.
   *
   * @return array<string, mixed>
   *   The settings.
   *
   * @phpstan-impure
   */
  protected function settingsData(): array {
    $data = $this->container->get('config.factory')->get('integration_report.settings')->getRawData();
    unset($data['_core']);

    return $data;
  }

  /**
   * Joins the lines of a mail body with single spaces.
   */
  protected function normalize(string $body): string {
    return trim((string) preg_replace('/\s+/', ' ', $body));
  }

}
