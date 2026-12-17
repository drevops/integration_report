<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;

/**
 * A step that runs a closure, for steps written inline in define().
 */
final class CallbackStep extends StepBase {

  /**
   * Constructs a CallbackStep.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   * @param \Closure(\Drupal\integration_report\Step\StepContext): \Drupal\integration_report\Result\StepResult $callback
   *   The closure that runs the step.
   */
  public function __construct(
    string $id,
    string|TranslatableMarkup $label,
    protected readonly \Closure $callback,
  ) {
    parent::__construct($id, $label);
  }

  /**
   * {@inheritdoc}
   */
  public function run(StepContext $context): StepResult {
    return ($this->callback)($context);
  }

}
