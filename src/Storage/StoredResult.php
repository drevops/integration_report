<?php

declare(strict_types=1);

namespace Drupal\integration_report\Storage;

use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;

/**
 * The last result of a check that a scheduled run stored.
 *
 * Holds only plain values, so it outlives the step objects and messages of
 * the run that produced it.
 */
final readonly class StoredResult {

  /**
   * Constructs a StoredResult.
   *
   * @param \Drupal\integration_report\Result\ResultStatus $status
   *   The status of the check: Pass, Slow or Fail.
   * @param int $time
   *   The Unix timestamp of the run.
   * @param int $duration
   *   The time the steps took together, in milliseconds.
   * @param string $failedStep
   *   The label of the step that failed, or an empty string.
   * @param string $message
   *   The message of the step that failed, as plain text cut to
   *   StepResult::MAX_SHORT_MESSAGE_LENGTH, or an empty string.
   */
  public function __construct(
    public ResultStatus $status,
    public int $time,
    public int $duration = 0,
    public string $failedStep = '',
    public string $message = '',
  ) {}

  /**
   * Creates a stored result from the result of a check.
   *
   * @param \Drupal\integration_report\Result\CheckResult $result
   *   The result of the check.
   * @param int $time
   *   The Unix timestamp of the run.
   */
  public static function fromCheckResult(CheckResult $result, int $time): self {
    $failed_step = $result->failedStep();

    if (!$failed_step instanceof StepResult) {
      return new self($result->status(), $time, $result->time());
    }

    return new self($result->status(), $time, $result->time(), (string) $failed_step->stepLabel, $failed_step->shortMessage());
  }

  /**
   * Creates a stored result from the values of toArray().
   *
   * @param array<mixed> $values
   *   The values.
   *
   * @return self|null
   *   The stored result, or NULL when the values are not a stored result.
   */
  public static function fromArray(array $values): ?self {
    $status = is_string($values['status'] ?? NULL) ? ResultStatus::tryFrom($values['status']) : NULL;

    if (!$status instanceof ResultStatus || !is_int($values['time'] ?? NULL)) {
      return NULL;
    }

    $duration = $values['duration'] ?? 0;
    $failed_step = $values['failed_step'] ?? '';
    $message = $values['message'] ?? '';

    return new self($status, $values['time'], is_int($duration) ? $duration : 0, is_string($failed_step) ? $failed_step : '', is_string($message) ? $message : '');
  }

  /**
   * Returns the values to store.
   *
   * @return array{status: string, time: int, duration: int, failed_step: string, message: string}
   *   The values.
   */
  public function toArray(): array {
    return [
      'status' => $this->status->value,
      'time' => $this->time,
      'duration' => $this->duration,
      'failed_step' => $this->failedStep,
      'message' => $this->message,
    ];
  }

}
