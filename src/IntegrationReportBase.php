<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Base class for integration report plugins.
 *
 * Reads the report settings from the plugin definition. The create() factory
 * of PluginBase autowires the constructor arguments that follow the 3 plugin
 * arguments.
 */
abstract class IntegrationReportBase extends PluginBase implements IntegrationReportInterface, ContainerFactoryPluginInterface {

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
  public function usesCallback(): bool {
    return $this->getDefinitionValue('useCallback') !== FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function isSecureCallback(): ?bool {
    $secure = $this->getDefinitionValue('secureCallback');

    return is_bool($secure) ? $secure : NULL;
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
  public function callback(): array {
    return [
      'success' => FALSE,
      'messages' => [
        $this->t('Implement callback() in the %id report or set "useCallback: FALSE" in its attribute.', [
          '%id' => $this->getPluginId(),
        ]),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [];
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
