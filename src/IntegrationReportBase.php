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
    return $this->pluginDefinition['label'] ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string|TranslatableMarkup {
    return $this->pluginDefinition['description'] ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return $this->pluginDefinition['libraries'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function usesCallback(): bool {
    return $this->pluginDefinition['useCallback'] ?? TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function isSecureCallback(): ?bool {
    return $this->pluginDefinition['secureCallback'] ?? NULL;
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

}
