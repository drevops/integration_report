<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\integration_report\Attribute\IntegrationReport;

/**
 * Plugin manager for integration reports.
 *
 * @see \Drupal\integration_report\Attribute\IntegrationReport
 * @see \Drupal\integration_report\IntegrationReportInterface
 * @see hook_integration_report_info_alter()
 */
class IntegrationReportPluginManager extends DefaultPluginManager implements IntegrationReportPluginManagerInterface {

  /**
   * Constructs an IntegrationReportPluginManager.
   *
   * @param \Traversable<string, string> $namespaces
   *   Namespaces to search for plugins, keyed by namespace, with the path as
   *   the value.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend for the plugin definitions.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler that invokes the alter hook.
   */
  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/IntegrationReport', $namespaces, $module_handler, IntegrationReportInterface::class, IntegrationReport::class);

    $this->alterInfo('integration_report_info');
    $this->setCacheBackend($cache_backend, 'integration_report_plugins');
  }

  /**
   * {@inheritdoc}
   */
  public function getReports(): array {
    $definitions = $this->getDefinitions();

    uasort($definitions, static::compareDefinitions(...));

    $reports = [];

    foreach (array_keys($definitions) as $id) {
      $report = $this->createInstance($id);

      if ($report instanceof IntegrationReportInterface) {
        $reports[$id] = $report;
      }
    }

    return $reports;
  }

  /**
   * {@inheritdoc}
   */
  public function getReport(string $id): ?IntegrationReportInterface {
    if (!$this->hasDefinition($id)) {
      return NULL;
    }

    $report = $this->createInstance($id);

    return $report instanceof IntegrationReportInterface ? $report : NULL;
  }

  /**
   * Compares 2 definitions by weight and then by label.
   *
   * @param array<string, mixed> $a
   *   The first definition.
   * @param array<string, mixed> $b
   *   The second definition.
   *
   * @return int
   *   A negative number, 0 or a positive number, as uasort() expects.
   */
  protected static function compareDefinitions(array $a, array $b): int {
    return [$a['weight'] ?? 0, (string) $a['label']] <=> [$b['weight'] ?? 0, (string) $b['label']];
  }

}
