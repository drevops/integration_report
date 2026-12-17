<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\integration_report\Attribute\Integration;

/**
 * Plugin manager for integrations.
 *
 * @see \Drupal\integration_report\Attribute\Integration
 * @see \Drupal\integration_report\IntegrationInterface
 * @see hook_integration_report_info_alter()
 */
class IntegrationPluginManager extends DefaultPluginManager implements IntegrationPluginManagerInterface {

  /**
   * Constructs an IntegrationPluginManager.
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
    parent::__construct('Plugin/Integration', $namespaces, $module_handler, IntegrationInterface::class, Integration::class);

    $this->alterInfo('integration_report_info');
    $this->setCacheBackend($cache_backend, 'integration_report_plugins');
  }

  /**
   * {@inheritdoc}
   */
  public function getIntegrations(): array {
    $definitions = $this->getDefinitions();

    uasort($definitions, static::compareDefinitions(...));

    $integrations = [];

    foreach (array_keys($definitions) as $id) {
      $integration = $this->createInstance($id);

      if ($integration instanceof IntegrationInterface) {
        $integrations[$id] = $integration;
      }
    }

    return $integrations;
  }

  /**
   * {@inheritdoc}
   */
  public function getIntegration(string $id): ?IntegrationInterface {
    if (!$this->hasDefinition($id)) {
      return NULL;
    }

    $integration = $this->createInstance($id);

    return $integration instanceof IntegrationInterface ? $integration : NULL;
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
