<?php

declare(strict_types=1);

namespace Drupal\integration_report\Result;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The result of 1 step.
 *
 * A step returns a result from pass(), fail() or skipped(). The check runner
 * adds the step ID, the step label and the time taken.
 */
final readonly class StepResult {

  /**
   * The longest message that shortMessage() returns, in characters.
   */
  const int MAX_SHORT_MESSAGE_LENGTH = 1000;

  /**
   * Constructs a StepResult.
   *
   * @param \Drupal\integration_report\Result\ResultStatus $status
   *   Pass, Fail or Skipped.
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message for the report. A string is escaped when rendered; markup
   *   is filtered on the report page.
   * @param mixed $value
   *   A value that later steps of the check read from the step context.
   * @param int $time
   *   The time the step took, in milliseconds.
   * @param string $stepId
   *   The ID of the step.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $stepLabel
   *   The label of the step.
   */
  protected function __construct(
    public ResultStatus $status,
    public string|MarkupInterface|null $message = NULL,
    public mixed $value = NULL,
    public int $time = 0,
    public string $stepId = '',
    public string|TranslatableMarkup $stepLabel = '',
  ) {}

  /**
   * Creates a passing result.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message for the report.
   * @param mixed $value
   *   A value that later steps of the check can read.
   */
  public static function pass(string|MarkupInterface|null $message = NULL, mixed $value = NULL): self {
    return new self(ResultStatus::Pass, $message, $value);
  }

  /**
   * Creates a failing result.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message for the report, such as what was expected.
   */
  public static function fail(string|MarkupInterface|null $message = NULL): self {
    return new self(ResultStatus::Fail, $message);
  }

  /**
   * Creates a result for a step that did not run.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message for the report, such as why the step did not run.
   */
  public static function skipped(string|MarkupInterface|null $message = NULL): self {
    return new self(ResultStatus::Skipped, $message);
  }

  /**
   * Returns a copy with the step ID, the step label and the time taken.
   *
   * @param string $step_id
   *   The ID of the step.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $step_label
   *   The label of the step.
   * @param int $time
   *   The time the step took, in milliseconds.
   */
  public function forStep(string $step_id, string|TranslatableMarkup $step_label, int $time): self {
    return new self($this->status, $this->message, $this->value, max(0, $time), $step_id, $step_label);
  }

  /**
   * Returns a copy without the value for later steps.
   */
  public function withoutValue(): self {
    return new self($this->status, $this->message, NULL, $this->time, $this->stepId, $this->stepLabel);
  }

  /**
   * Returns whether the step passed.
   */
  public function passed(): bool {
    return $this->status === ResultStatus::Pass;
  }

  /**
   * Returns the message as plain text, or an empty string when there is none.
   *
   * A string message is already plain text. Markup has its tags removed and
   * its entities decoded.
   */
  public function plainMessage(): string {
    if ($this->message instanceof MarkupInterface) {
      return trim(PlainTextOutput::renderFromHtml((string) $this->message));
    }

    return $this->message ?? '';
  }

  /**
   * Returns the plain text of the message, cut to a fixed length.
   *
   * A message can hold text of any length from the service that the step calls.
   */
  public function shortMessage(): string {
    return Unicode::truncate($this->plainMessage(), self::MAX_SHORT_MESSAGE_LENGTH, FALSE, TRUE);
  }

}
