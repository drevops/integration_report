<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Component\Plugin\PluginManagerInterface;

/**
 * Discovers and instantiates integration report plugins.
 */
interface IntegrationReportPluginManagerInterface extends PluginManagerInterface {

  /**
   * Returns every report, in display order.
   *
   * @return \Drupal\integration_report\IntegrationReportInterface[]
   *   Report instances keyed by plugin ID, sorted by weight and then by label.
   */
  public function getReports(): array;

  /**
   * Returns a single report.
   *
   * @param string $id
   *   The plugin ID.
   *
   * @return \Drupal\integration_report\IntegrationReportInterface|null
   *   The report, or NULL when no plugin has this ID.
   */
  public function getReport(string $id): ?IntegrationReportInterface;

}
