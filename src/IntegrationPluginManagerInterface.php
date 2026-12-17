<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Component\Plugin\PluginManagerInterface;

/**
 * Discovers and instantiates integration plugins.
 */
interface IntegrationPluginManagerInterface extends PluginManagerInterface {

  /**
   * Returns every integration, in display order.
   *
   * @return array<string, \Drupal\integration_report\IntegrationInterface>
   *   Integrations keyed by plugin ID, sorted by weight and then by label.
   */
  public function getIntegrations(): array;

  /**
   * Returns a single integration.
   *
   * @param string $id
   *   The plugin ID.
   *
   * @return \Drupal\integration_report\IntegrationInterface|null
   *   The integration, or NULL when no plugin has this ID.
   */
  public function getIntegration(string $id): ?IntegrationInterface;

}
