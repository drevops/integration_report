<?php

declare(strict_types=1);

namespace Drupal\integration_report\Notification;

use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\StepResult;

/**
 * A check that started failing or recovered in a run.
 */
final readonly class CheckChange {

  /**
   * Constructs a CheckChange.
   *
   * @param \Drupal\integration_report\Result\IntegrationResult $integration
   *   The result of the integration that the check belongs to.
   * @param \Drupal\integration_report\Result\CheckResult $check
   *   The result of the check in the run.
   * @param \Drupal\integration_report\Notification\StatusChange $change
   *   The change.
   */
  public function __construct(
    public IntegrationResult $integration,
    public CheckResult $check,
    public StatusChange $change,
  ) {}

  /**
   * Returns the result of the step that failed, or NULL after a recovery.
   */
  public function failedStep(): ?StepResult {
    return $this->check->failedStep();
  }

}
