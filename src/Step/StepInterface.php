<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;

/**
 * A step: 1 test inside a check, with 1 result.
 *
 * @see \Drupal\integration_report\Step\StepBase
 */
interface StepInterface {

  /**
   * Returns the ID of the step, unique within its check.
   */
  public function id(): string;

  /**
   * Returns the label of the step on the report page.
   */
  public function label(): string|TranslatableMarkup;

  /**
   * Runs the step.
   *
   * The check runner records an exception thrown here as a failure, and
   * writes its details to the site log only.
   *
   * @param \Drupal\integration_report\Step\StepContext $context
   *   The HTTP client and the results of the earlier steps.
   *
   * @return \Drupal\integration_report\Result\StepResult
   *   The result of the step.
   */
  public function run(StepContext $context): StepResult;

}
