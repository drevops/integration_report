<?php

declare(strict_types=1);

namespace Drupal\integration_report\Result;

/**
 * The result of 1 check: the results of its steps, in order.
 */
final readonly class CheckResult {

  /**
   * Constructs a CheckResult.
   *
   * @param string $checkId
   *   The ID of the check.
   * @param list<\Drupal\integration_report\Result\StepResult> $stepResults
   *   The results of the steps, in the order the steps ran.
   * @param int $slowAfter
   *   The time in milliseconds from which a passing check counts as slow.
   */
  public function __construct(
    public string $checkId,
    public array $stepResults,
    public int $slowAfter,
  ) {}

  /**
   * Returns the status of the check.
   *
   * A failed step fails the check. Otherwise the check is slow when its
   * steps together took at least the slow threshold.
   */
  public function status(): ResultStatus {
    foreach ($this->stepResults as $step_result) {
      if ($step_result->status === ResultStatus::Fail) {
        return ResultStatus::Fail;
      }
    }

    return $this->time() >= $this->slowAfter ? ResultStatus::Slow : ResultStatus::Pass;
  }

  /**
   * Returns the time all steps took together, in milliseconds.
   */
  public function time(): int {
    return array_sum(array_map(static fn(StepResult $step_result): int => $step_result->time, $this->stepResults));
  }

}
