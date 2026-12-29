<?php

declare(strict_types=1);

namespace Drupal\integration_report\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Report\ReportedCheck;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Schedule\ScheduledRunnerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Integration Report.
 */
final class IntegrationReportCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * Constructs the commands.
   *
   * @param \Drupal\integration_report\Schedule\ScheduledRunnerInterface $scheduledRunner
   *   The scheduled runner.
   */
  public function __construct(
    protected ScheduledRunnerInterface $scheduledRunner,
  ) {
    parent::__construct();
  }

  /**
   * Runs the server steps of the included checks and prints the results.
   *
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @return \Consolidation\OutputFormatters\StructuredData\RowsOfFields
   *   1 row per check.
   */
  #[CLI\Command(name: 'integration-report:run', aliases: ['ir:run'])]
  #[CLI\Help(description: 'Runs the server steps of the included checks as a scheduled run does: it stores the results and notifies on changes. Browser checks do not run.')]
  #[CLI\FieldLabels(labels: [
    'integration' => 'Integration',
    'check' => 'Check',
    'status' => 'Status',
    'time' => 'Time (ms)',
    'message' => 'Message',
  ])]
  #[CLI\Usage(name: 'drush integration-report:run', description: 'Run the checks and print a table of the results.')]
  #[CLI\Usage(name: 'drush ir:run --format=json', description: 'Run the checks and print the results as JSON.')]
  public function run(array $options = ['format' => 'table']): RowsOfFields {
    return new RowsOfFields($this->buildRows($this->scheduledRunner->run()));
  }

  /**
   * Builds 1 row per check of a report.
   *
   * @param \Drupal\integration_report\Report\Report $report
   *   The report.
   *
   * @return list<array{integration: string, check: string, status: string, time: int, message: string}>
   *   The rows.
   */
  protected function buildRows(Report $report): array {
    return array_map($this->buildRow(...), $report->checks());
  }

  /**
   * Builds the row of a check.
   *
   * @param \Drupal\integration_report\Report\ReportedCheck $reported
   *   The check with its integration.
   *
   * @return array{integration: string, check: string, status: string, time: int, message: string}
   *   The row.
   */
  protected function buildRow(ReportedCheck $reported): array {
    $check = $reported->check;
    $failed_step = $check->failedStep();

    $status = match ($check->status()) {
      ResultStatus::Pass => 'Pass',
      ResultStatus::Slow => 'Slow',
      ResultStatus::Fail => 'Fail',
      ResultStatus::Skipped => 'Not run',
    };

    $message = match (TRUE) {
      !$check->ran() => 'Browser checks run only on the report page.',
      $failed_step instanceof StepResult => trim($failed_step->stepLabel . ': ' . $failed_step->plainMessage(), ' :'),
      default => '',
    };

    return [
      'integration' => $this->toTerminalText((string) $reported->integration->label),
      'check' => $this->toTerminalText((string) $check->label),
      'status' => $status,
      'time' => $check->time(),
      'message' => $this->toTerminalText($message),
    ];
  }

  /**
   * Returns text that the terminal prints as it is.
   *
   * A step message can hold text from the service it checks. Control characters
   * become spaces, because escape sequences would restyle or rewrite the
   * terminal output. A space after '<' keeps Symfony Console from reading a
   * style tag. Its own escape character would make the JSON output invalid.
   *
   * A pattern with the 'u' modifier fails on invalid UTF-8, so a substitute
   * character replaces each invalid byte first.
   *
   * @param string $text
   *   The text.
   */
  protected function toTerminalText(string $text): string {
    return (string) preg_replace(['/[\x00-\x1F\x7F\x{80}-\x{9F}]/u', '/<(?=[a-z\/])/i'], [' ', '< '], mb_scrub($text));
  }

}
