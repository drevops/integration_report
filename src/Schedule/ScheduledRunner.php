<?php

declare(strict_types=1);

namespace Drupal\integration_report\Schedule;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Http\ClientFactory;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Notification\CheckChange;
use Drupal\integration_report\Notification\Notification;
use Drupal\integration_report\Notification\NotifierInterface;
use Drupal\integration_report\Notification\StatusChange;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Runner\CheckRunnerInterface;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Runs the server steps of the included checks and notifies on changes.
 *
 * Checks that run only on page load are left out.
 */
class ScheduledRunner implements ScheduledRunnerInterface {

  /**
   * The name of the lock that keeps runs from overlapping.
   */
  const string LOCK_NAME = 'integration_report_scheduled_run';

  /**
   * Seconds the lock lasts. The run extends it before each check.
   */
  const float LOCK_TIMEOUT = 900.0;

  /**
   * The state key of the timestamp of the last run.
   */
  const string LAST_RUN_KEY = 'integration_report.last_run';

  /**
   * The step time limit in seconds when the settings have none.
   */
  const int DEFAULT_STEP_TIMEOUT = 10;

  /**
   * Constructs a ScheduledRunner.
   *
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $integrationManager
   *   The integration plugin manager.
   * @param \Drupal\integration_report\Runner\CheckRunnerInterface $checkRunner
   *   The check runner.
   * @param \Drupal\integration_report\Storage\ResultStoreInterface $resultStore
   *   The store of the last result of each check.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state, for the time of the last run.
   * @param \Drupal\Core\Lock\LockBackendInterface $lock
   *   The lock backend.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Http\ClientFactory $httpClientFactory
   *   The HTTP client factory, for a client with the step time limit.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   * @param iterable<\Drupal\integration_report\Notification\NotifierInterface> $notifiers
   *   The notifiers.
   */
  public function __construct(
    protected IntegrationPluginManagerInterface $integrationManager,
    protected CheckRunnerInterface $checkRunner,
    protected ResultStoreInterface $resultStore,
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    #[Autowire(service: 'lock')]
    protected LockBackendInterface $lock,
    protected TimeInterface $time,
    protected ClientFactory $httpClientFactory,
    #[Autowire(service: 'logger.channel.integration_report')]
    protected LoggerInterface $logger,
    #[AutowireIterator(NotifierInterface::TAG)]
    protected iterable $notifiers,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function run(): Report {
    $this->acquireLock();

    try {
      return $this->runChecks();
    }
    finally {
      $this->lock->release(static::LOCK_NAME);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function runIfDue(): ?Report {
    if (!$this->isDue()) {
      return NULL;
    }

    try {
      $this->acquireLock();
    }
    catch (RunInProgressException) {
      return NULL;
    }

    try {
      // The state holds the values that this request loaded, and another
      // request can finish a run before this one gets the lock.
      $this->state->resetCache();

      return $this->isDue() ? $this->runChecks() : NULL;
    }
    catch (RunInProgressException) {
      return NULL;
    }
    finally {
      $this->lock->release(static::LOCK_NAME);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getInterval(): int {
    $interval = $this->settings()->get('interval');

    return is_int($interval) && $interval > 0 ? $interval : 0;
  }

  /**
   * {@inheritdoc}
   */
  public function getLastRun(): ?int {
    $last_run = $this->state->get(static::LAST_RUN_KEY);

    return is_int($last_run) ? $last_run : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getNextRun(): ?int {
    $interval = $this->getInterval();

    if ($interval === 0) {
      return NULL;
    }

    $last_run = $this->getLastRun();

    return $last_run === NULL ? $this->time->getRequestTime() : $last_run + $interval;
  }

  /**
   * {@inheritdoc}
   */
  public function isRunning(): bool {
    return !$this->lock->lockMayBeAvailable(static::LOCK_NAME);
  }

  /**
   * {@inheritdoc}
   */
  public function getCheckSchedule(string $integration_id, CheckDefinition $check): CheckSchedule {
    if (!$check->runOn->onSchedule()) {
      return CheckSchedule::PageOnly;
    }

    if (!$this->isIncluded($this->includedIds(), $integration_id, $check->id)) {
      return CheckSchedule::NotSelected;
    }

    return $check->isBrowser() ? CheckSchedule::NeedsBrowser : CheckSchedule::Scheduled;
  }

  /**
   * Returns whether the interval has passed since the last run.
   *
   * @phpstan-impure
   */
  protected function isDue(): bool {
    $next_run = $this->getNextRun();

    return $next_run !== NULL && $this->time->getRequestTime() >= $next_run;
  }

  /**
   * Takes the lock of the runs, or extends it when this run holds it.
   *
   * @throws \Drupal\integration_report\Schedule\RunInProgressException
   *   When another run holds the lock.
   */
  protected function acquireLock(): void {
    if (!$this->lock->acquire(static::LOCK_NAME, static::LOCK_TIMEOUT)) {
      throw new RunInProgressException('Another run of the integration checks is in progress.');
    }
  }

  /**
   * Runs the included checks, stores their results and notifies on changes.
   *
   * The caller holds the lock.
   */
  protected function runChecks(): Report {
    $time = $this->time->getRequestTime();
    $this->state->set(static::LAST_RUN_KEY, $time);

    $report = $this->buildReport($time);
    // A run that lost the lock during its last check has outdated results.
    $this->acquireLock();
    $this->storeResults($report);

    return $report;
  }

  /**
   * Runs the included checks and returns their report.
   *
   * @param int $time
   *   The Unix timestamp of the run.
   */
  protected function buildReport(int $time): Report {
    $http_client = $this->createHttpClient();
    $integration_results = [];

    foreach ($this->integrationManager->getIntegrations() as $integration) {
      if (!$integration->access()) {
        continue;
      }

      $check_results = [];

      foreach ($this->getChecks($integration) as $check) {
        $schedule = $this->getCheckSchedule($integration->getPluginId(), $check);

        if (!$check->access || $schedule === CheckSchedule::PageOnly || $schedule === CheckSchedule::NotSelected) {
          continue;
        }

        // The report lists an included browser check with no step results.
        if ($schedule === CheckSchedule::NeedsBrowser) {
          $check_results[] = new CheckResult($check->id, [], $check->slowAfter, $check->label);
          continue;
        }

        $this->acquireLock();
        // The values are for later steps of the same check and can be large.
        $check_results[] = $this->checkRunner->run($check, $http_client)->withoutValues();
      }

      if ($check_results !== []) {
        $integration_results[] = new IntegrationResult($integration->getPluginId(), $check_results, $integration->label());
      }
    }

    return new Report($time, $integration_results);
  }

  /**
   * Stores the result of each check that ran and notifies on the changes.
   *
   * A result that can't be stored leaves the other results and their
   * notification intact. The first exception is thrown again at the end.
   *
   * @param \Drupal\integration_report\Report\Report $report
   *   The report.
   */
  protected function storeResults(Report $report): void {
    $changes = [];
    $unknown = [];
    $first_exception = NULL;

    foreach ($report->checks() as $reported) {
      if (!$reported->check->ran()) {
        continue;
      }

      $integration_id = $reported->integration->integrationId;
      $check_id = $reported->check->checkId;

      try {
        $previous = $this->resultStore->get($integration_id, $check_id);
        $change = StatusChange::between($previous?->status, $reported->check->status());
        $this->resultStore->set($integration_id, $check_id, StoredResult::fromCheckResult($reported->check, $report->time));
      }
      catch (\Throwable $exception) {
        Error::logException($this->logger, $exception);
        $first_exception ??= $exception;
        $unknown[] = $integration_id . '/' . $check_id;
        continue;
      }

      if ($change instanceof StatusChange) {
        $changes[] = new CheckChange($reported->integration, $reported->check, $change);
      }
    }

    if ($changes !== []) {
      $this->notify(new Notification($report, $changes, $this->settings()->get('digest') === TRUE, $unknown));
    }

    if ($first_exception instanceof \Throwable) {
      throw $first_exception;
    }
  }

  /**
   * Sends a notification through every notifier.
   *
   * @param \Drupal\integration_report\Notification\Notification $notification
   *   The notification.
   */
  protected function notify(Notification $notification): void {
    foreach ($this->notifiers as $notifier) {
      // A failing notifier leaves the others and the stored results intact.
      try {
        $notifier->notify($notification);
      }
      catch (\Throwable $exception) {
        Error::logException($this->logger, $exception);
      }
    }
  }

  /**
   * Returns the checks of an integration, or none when define() throws.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   *
   * @return list<\Drupal\integration_report\Definition\CheckDefinition>
   *   The checks.
   */
  protected function getChecks(IntegrationInterface $integration): array {
    try {
      return $integration->getChecks();
    }
    catch (\Throwable $exception) {
      Error::logException($this->logger, $exception);

      return [];
    }
  }

  /**
   * Returns whether a check is included in scheduled runs.
   *
   * @param list<string> $include
   *   The included integration plugin IDs and '{integration}/{check}' keys,
   *   or an empty list for all.
   * @param string $integration_id
   *   The integration plugin ID.
   * @param string $check_id
   *   The check ID.
   */
  protected function isIncluded(array $include, string $integration_id, string $check_id): bool {
    return $include === [] || in_array($integration_id, $include, TRUE) || in_array($integration_id . '/' . $check_id, $include, TRUE);
  }

  /**
   * Returns the included integrations and checks from the settings.
   *
   * @return list<string>
   *   The included integration plugin IDs and '{integration}/{check}' keys.
   */
  protected function includedIds(): array {
    $include = $this->settings()->get('include');

    return is_array($include) ? array_values(array_filter($include, is_string(...))) : [];
  }

  /**
   * Creates the HTTP client that steps get, with the step time limit.
   */
  protected function createHttpClient(): ClientInterface {
    $timeout = $this->settings()->get('step_timeout');
    $timeout = is_int($timeout) && $timeout > 0 ? $timeout : static::DEFAULT_STEP_TIMEOUT;

    return $this->httpClientFactory->fromOptions(['timeout' => $timeout, 'connect_timeout' => $timeout]);
  }

  /**
   * Returns the settings.
   */
  protected function settings(): ImmutableConfig {
    return $this->configFactory->get('integration_report.settings');
  }

}
