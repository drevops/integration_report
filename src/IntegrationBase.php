<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\Definition\CheckDefinition;

/**
 * Base class for integration plugins.
 *
 * Reads the integration settings from the plugin definition. The create()
 * factory of PluginBase autowires the constructor arguments that follow the 3
 * plugin arguments.
 */
abstract class IntegrationBase extends PluginBase implements IntegrationInterface, ContainerFactoryPluginInterface {

  /**
   * The checks that define() adds, keyed by check ID.
   *
   * NULL until the first call to getChecks() or getCheck().
   *
   * @var array<string, \Drupal\integration_report\Definition\CheckDefinition>|null
   */
  protected ?array $checks = NULL;

  /**
   * {@inheritdoc}
   */
  public function label(): string|TranslatableMarkup {
    return $this->getTextDefinitionValue('label');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string|TranslatableMarkup {
    return $this->getTextDefinitionValue('description');
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    $libraries = $this->getDefinitionValue('libraries');

    return is_array($libraries) ? array_values(array_filter($libraries, is_string(...))) : [];
  }

  /**
   * {@inheritdoc}
   */
  public function usesHttps(): ?bool {
    $https = $this->getDefinitionValue('https');

    return is_bool($https) ? $https : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function access(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getChecks(): array {
    return array_values($this->buildChecks());
  }

  /**
   * {@inheritdoc}
   */
  public function getCheck(string $id): ?CheckDefinition {
    return $this->buildChecks()[$id] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [];
  }

  /**
   * Runs define() once and returns its checks.
   *
   * @return array<string, \Drupal\integration_report\Definition\CheckDefinition>
   *   The checks, keyed by check ID.
   */
  protected function buildChecks(): array {
    if ($this->checks === NULL) {
      $builder = new IntegrationBuilder();
      $this->define($builder);
      $checks = [];

      foreach ($builder->build() as $check) {
        $checks[$check->id] = $check;
      }

      // Cache only a complete set, so a failed build throws on every call.
      $this->checks = $checks;
    }

    return $this->checks;
  }

  /**
   * Returns a value of the plugin definition.
   *
   * @param string $key
   *   The definition key.
   *
   * @return mixed
   *   The value, or NULL when the definition has no such key.
   */
  protected function getDefinitionValue(string $key): mixed {
    $definition = $this->getPluginDefinition();

    return is_array($definition) ? ($definition[$key] ?? NULL) : NULL;
  }

  /**
   * Returns a text value of the plugin definition.
   *
   * @param string $key
   *   The definition key.
   *
   * @return string|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The value, or an empty string when it is missing or not text.
   */
  protected function getTextDefinitionValue(string $key): string|TranslatableMarkup {
    $value = $this->getDefinitionValue($key);

    return is_string($value) || $value instanceof TranslatableMarkup ? $value : '';
  }

}
