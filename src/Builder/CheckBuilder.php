<?php

declare(strict_types=1);

namespace Drupal\integration_report\Builder;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Step\StepInterface;

/**
 * Collects the steps and settings of 1 check.
 *
 * Returned by IntegrationBuilder::check().
 */
final class CheckBuilder {

  /**
   * The text under the label.
   */
  protected string|TranslatableMarkup $description = '';

  /**
   * The steps, keyed by step ID, in the order they run.
   *
   * @var array<string, \Drupal\integration_report\Step\StepInterface>
   */
  protected array $steps = [];

  /**
   * The time in milliseconds from which a passing check counts as slow.
   */
  protected int $slowAfter = CheckDefinition::DEFAULT_SLOW_AFTER;

  /**
   * Whether the check is available in this environment.
   */
  protected bool $access = TRUE;

  /**
   * Constructs a CheckBuilder.
   *
   * @param string $id
   *   The ID of the check, unique within its integration.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the check on the report page.
   */
  public function __construct(
    protected readonly string $id,
    protected readonly string|TranslatableMarkup $label,
  ) {
    IntegrationBuilder::assertValidId($id, 'check');
  }

  /**
   * Sets the text under the label.
   */
  public function description(string|TranslatableMarkup $description): self {
    $this->description = $description;

    return $this;
  }

  /**
   * Adds a step. Steps run in the order they are added.
   *
   * @throws \InvalidArgumentException
   *   When the step ID is invalid or already used in this check.
   */
  public function step(StepInterface $step): self {
    $id = $step->id();
    IntegrationBuilder::assertValidId($id, 'step');

    if (isset($this->steps[$id])) {
      throw new \InvalidArgumentException(sprintf('Check "%s" already has a step with ID "%s".', $this->id, $id));
    }

    $this->steps[$id] = $step;

    return $this;
  }

  /**
   * Sets the time from which a passing check counts as slow.
   *
   * @param int $milliseconds
   *   The time in milliseconds, at least 1.
   *
   * @throws \InvalidArgumentException
   *   When the time is less than 1.
   */
  public function slowAfter(int $milliseconds): self {
    if ($milliseconds < 1) {
      throw new \InvalidArgumentException(sprintf('The slow threshold of check "%s" must be at least 1 millisecond.', $this->id));
    }

    $this->slowAfter = $milliseconds;

    return $this;
  }

  /**
   * Sets whether the check is available in this environment.
   *
   * The report page leaves out a check without access, and its URL returns
   * 403.
   */
  public function access(bool $access): self {
    $this->access = $access;

    return $this;
  }

  /**
   * Returns the check.
   *
   * @throws \LogicException
   *   When the check has no steps.
   */
  public function build(): CheckDefinition {
    if ($this->steps === []) {
      throw new \LogicException(sprintf('Check "%s" has no steps.', $this->id));
    }

    return new CheckDefinition($this->id, $this->label, $this->description, array_values($this->steps), $this->slowAfter, $this->access);
  }

}
