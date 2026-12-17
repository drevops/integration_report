<?php

declare(strict_types=1);

namespace Drupal\integration_report\Definition;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A check: 1 part of an integration that can break on its own.
 *
 * Built by \Drupal\integration_report\Builder\CheckBuilder.
 */
final readonly class CheckDefinition {

  /**
   * The time in milliseconds from which a passing check counts as slow.
   */
  const int DEFAULT_SLOW_AFTER = 10000;

  /**
   * Constructs a CheckDefinition.
   *
   * @param string $id
   *   The ID of the check, unique within its integration.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the check on the report page.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The text under the label.
   * @param list<\Drupal\integration_report\Step\StepInterface> $steps
   *   The steps, in the order they run.
   * @param int $slowAfter
   *   The time in milliseconds from which a passing check counts as slow.
   * @param bool $access
   *   Whether the check is available in this environment.
   */
  public function __construct(
    public string $id,
    public string|TranslatableMarkup $label,
    public string|TranslatableMarkup $description,
    public array $steps,
    public int $slowAfter = self::DEFAULT_SLOW_AFTER,
    public bool $access = TRUE,
  ) {}

}
