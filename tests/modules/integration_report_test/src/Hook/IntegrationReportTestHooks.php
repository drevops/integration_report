<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;

/**
 * Hook implementations for the Integration Report Test module.
 */
class IntegrationReportTestHooks {

  /**
   * Constructs the hook implementations.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * Implements hook_integration_report_info_alter().
   *
   * @param array<string, mixed> $definitions
   *   The report plugin definitions, keyed by plugin ID.
   */
  #[Hook('integration_report_info_alter')]
  public function integrationReportInfoAlter(array &$definitions): void {
    // Each key of the state value is a plugin ID, and its value replaces
    // entries of that definition, or removes the definition when NULL.
    foreach ($this->state->get('integration_report_test.info_alter', []) as $id => $overrides) {
      if ($overrides === NULL) {
        unset($definitions[$id]);
        continue;
      }

      if (is_array($overrides) && isset($definitions[$id]) && is_array($definitions[$id])) {
        $definitions[$id] = $overrides + $definitions[$id];
      }
    }
  }

}
