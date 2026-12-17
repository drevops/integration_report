<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Base class for steps.
 *
 * Holds the ID and the label. A step class implements run().
 */
abstract class StepBase implements StepInterface {

  use StringTranslationTrait;

  /**
   * Constructs the step.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   */
  public function __construct(
    protected readonly string $id,
    protected readonly string|TranslatableMarkup $label,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return $this->id;
  }

  /**
   * {@inheritdoc}
   */
  public function label(): string|TranslatableMarkup {
    return $this->label;
  }

}
