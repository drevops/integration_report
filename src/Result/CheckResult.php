<?php

declare(strict_types=1);

namespace Drupal\integration_report\Result;

use Drupal\Core\StringTranslation\TranslatableMarkup;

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
   *   The results of the steps, in the order the steps ran. Empty when the
   *   check did not run.
   * @param int $slowAfter
   *   The time in milliseconds from which a passing check counts as slow.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the check.
   */
  public function __construct(
    public string $checkId,
    public array $stepResults,
    public int $slowAfter,
    public string|TranslatableMarkup $label = '',
  ) {}

  /**
   * Returns the status of the check.
   *
   * A check without step results did not run, so it is Skipped. A failed step
   * fails the check. Otherwise the check is slow when its steps together took
   * at least the slow threshold.
   */
  public function status(): ResultStatus {
    if (!$this->ran()) {
      return ResultStatus::Skipped;
    }

    if ($this->failedStep() instanceof StepResult) {
      return ResultStatus::Fail;
    }

    return $this->time() >= $this->slowAfter ? ResultStatus::Slow : ResultStatus::Pass;
  }

  /**
   * Returns whether the check ran, which is when it has step results.
   */
  public function ran(): bool {
    return $this->stepResults !== [];
  }

  /**
   * Returns the result of the step that failed, or NULL when none failed.
   */
  public function failedStep(): ?StepResult {
    foreach ($this->stepResults as $step_result) {
      if ($step_result->status === ResultStatus::Fail) {
        return $step_result;
      }
    }

    return NULL;
  }

  /**
   * Returns a copy whose step results hold no values for later steps.
   */
  public function withoutValues(): self {
    return new self($this->checkId, array_map(static fn(StepResult $step_result): StepResult => $step_result->withoutValue(), $this->stepResults), $this->slowAfter, $this->label);
  }

  /**
   * Returns the time all steps took together, in milliseconds.
   */
  public function time(): int {
    return array_sum(array_map(static fn(StepResult $step_result): int => $step_result->time, $this->stepResults));
  }

}
