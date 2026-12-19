<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\FormattedDateDiff;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Schedule\CheckSchedule;
use Drupal\integration_report\Schedule\ScheduledRunnerInterface;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;

/**
 * Controller for the page that lists what scheduled runs run and their results.
 */
class ScheduledRunsController extends ControllerBase {

  /**
   * Constructs the controller. ControllerBase::create() autowires it.
   *
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $integrationManager
   *   The integration plugin manager.
   * @param \Drupal\integration_report\Schedule\ScheduledRunnerInterface $scheduledRunner
   *   The scheduled runner, for the schedule and the checks it runs.
   * @param \Drupal\integration_report\Storage\ResultStoreInterface $resultStore
   *   The store of the last scheduled result of each check.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected IntegrationPluginManagerInterface $integrationManager,
    protected ScheduledRunnerInterface $scheduledRunner,
    protected ResultStoreInterface $resultStore,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
  ) {}

  /**
   * Builds the scheduled runs page.
   *
   * The page holds a summary of the schedule and a table with a row per
   * accessible check of each accessible integration.
   *
   * @return array<mixed>
   *   A render array with a 'summary' and a 'checks' child.
   */
  public function page(): array {
    return [
      'summary' => [
        '#theme' => 'item_list',
        '#items' => $this->buildSummary(),
        '#attributes' => ['class' => ['integration-report-schedule-summary']],
      ],
      'checks' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Integration'),
          $this->t('Check'),
          $this->t('Scheduled'),
          $this->t('Last result'),
          $this->t('Last run'),
          $this->t('Message'),
        ],
        '#rows' => $this->buildRows(),
        '#empty' => $this->t('No integrations found.'),
        '#attributes' => ['class' => ['integration-report-schedule']],
      ],
      '#attached' => [
        'library' => ['integration_report/scheduled_runs'],
      ],
      // The relative times change with every request.
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Builds the lines about the schedule, the last run and the next run.
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The lines.
   */
  protected function buildSummary(): array {
    $interval = $this->scheduledRunner->getInterval();
    $last_run = $this->scheduledRunner->getLastRun();
    $next_run = $this->scheduledRunner->getNextRun();
    $items = [];

    $items[] = $interval === 0 ? $this->t('Scheduled runs are off.') : $this->t('Scheduled runs: every @interval.', ['@interval' => $this->dateFormatter->formatInterval($interval)]);

    $items[] = $last_run === NULL ? $this->t('Last run: never.') : $this->t('Last run: @date (@time ago).', [
      '@date' => $this->dateFormatter->format($last_run, 'short'),
      '@time' => $this->timeSince($last_run),
    ]);

    if ($next_run !== NULL) {
      $items[] = $next_run <= $this->time->getRequestTime() ? $this->t('Next run: due now, on the next cron run.') : $this->t('Next run: on the first cron run after @date (in @time).', [
        '@date' => $this->dateFormatter->format($next_run, 'short'),
        '@time' => $this->timeUntil($next_run),
      ]);
    }

    if ($this->scheduledRunner->isRunning()) {
      $items[] = $this->t('A run is in progress.');
    }

    return $items;
  }

  /**
   * Builds a row per accessible check of each accessible integration.
   *
   * @return list<array<mixed>>
   *   The table rows.
   */
  protected function buildRows(): array {
    $results = $this->resultStore->getAll();
    $rows = [];

    foreach ($this->integrationManager->getIntegrations() as $integration) {
      if (!$integration->access()) {
        continue;
      }

      try {
        $checks = $integration->getChecks();
      }
      catch (\Throwable $exception) {
        Error::logException($this->getLogger('integration_report'), $exception);
        $rows[] = [
          $integration->label(),
          [
            'data' => $this->buildStatus(ResultStatus::Fail, $this->t('The checks of this integration could not be loaded. The site log has the details.')),
            'colspan' => 5,
          ],
        ];
        continue;
      }

      foreach ($checks as $check) {
        if ($check->access) {
          $rows[] = $this->buildRow($integration, $check, $results);
        }
      }
    }

    return $rows;
  }

  /**
   * Builds the row of a check.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   * @param array<string, \Drupal\integration_report\Storage\StoredResult> $results
   *   The stored results, keyed by '{integration}/{check}'.
   *
   * @return array<mixed>
   *   The table row.
   */
  protected function buildRow(IntegrationInterface $integration, CheckDefinition $check, array $results): array {
    $schedule = $this->scheduledRunner->getCheckSchedule($integration->getPluginId(), $check);
    // A page-only check's stored result predates the setting.
    $result = $schedule === CheckSchedule::PageOnly ? NULL : ($results[$integration->getPluginId() . '/' . $check->id] ?? NULL);

    if (!$result instanceof StoredResult || $result->status === ResultStatus::Skipped) {
      return [$integration->label(), $check->label, $schedule->label(), $this->t('Not run yet'), '', ''];
    }

    return [
      $integration->label(),
      $check->label,
      $schedule->label(),
      [
        'data' => $this->buildStatus($result->status, sprintf('%s (%dms)', $result->status->label(), $result->duration)),
        'class' => ['integration-report-schedule__result'],
      ],
      [
        'data' => $this->t('@date (@time ago)', [
          '@date' => $this->dateFormatter->format($result->time, 'short'),
          '@time' => $this->timeSince($result->time),
        ]),
        'class' => ['integration-report-schedule__time'],
      ],
      ['data' => ['#plain_text' => $this->failureText($result)]],
    ];
  }

  /**
   * Builds a text in the colors of a status.
   *
   * @param \Drupal\integration_report\Result\ResultStatus $status
   *   The status: Pass, Slow or Fail.
   * @param string|\Stringable $text
   *   The text.
   *
   * @return array<mixed>
   *   A render array.
   */
  protected function buildStatus(ResultStatus $status, string|\Stringable $text): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#attributes' => [
        'class' => ['integration-report-schedule__status', 'integration-report-schedule__status--' . $status->value],
      ],
      'text' => ['#plain_text' => (string) $text],
    ];
  }

  /**
   * Returns the failed step and its message as plain text.
   *
   * @param \Drupal\integration_report\Storage\StoredResult $result
   *   The stored result.
   *
   * @return string
   *   The text, or an empty string when no step failed.
   */
  protected function failureText(StoredResult $result): string {
    if ($result->failedStep === '') {
      return '';
    }

    // The placeholder escapes the label, and the cell escapes the text again.
    return $result->message === '' ? PlainTextOutput::renderFromHtml((string) $this->t('@step failed.', ['@step' => $result->failedStep])) : $result->failedStep . ': ' . $result->message;
  }

  /**
   * Returns the time since a timestamp, such as '5 min'.
   *
   * @param int $timestamp
   *   The Unix timestamp.
   */
  protected function timeSince(int $timestamp): string {
    $time = $this->dateFormatter->formatTimeDiffSince($timestamp, ['granularity' => 1]);

    return $time instanceof FormattedDateDiff ? $time->getString() : $time;
  }

  /**
   * Returns the time until a timestamp, such as '5 min'.
   *
   * @param int $timestamp
   *   The Unix timestamp.
   */
  protected function timeUntil(int $timestamp): string {
    $time = $this->dateFormatter->formatTimeDiffUntil($timestamp, ['granularity' => 1]);

    return $time instanceof FormattedDateDiff ? $time->getString() : $time;
  }

}
