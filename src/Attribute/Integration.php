<?php

declare(strict_types=1);

namespace Drupal\integration_report\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines an integration plugin.
 *
 * Plugin classes live in the Plugin\Integration namespace of a module.
 *
 * @see \Drupal\integration_report\IntegrationInterface
 * @see \Drupal\integration_report\IntegrationPluginManager
 * @see integration_report.api.php
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class Integration extends Plugin {

  /**
   * Constructs an Integration attribute.
   *
   * @param string $id
   *   The plugin ID. It appears in the check URLs and the page markup.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The name of the integration on the report page.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   The text under the name.
   * @param int $weight
   *   The order on the report page. Lower weights come first; equal weights
   *   sort by label.
   * @param bool|null $https
   *   Whether the check frame URLs use HTTPS. NULL uses the protocol of the
   *   report page.
   * @param string[] $libraries
   *   Asset libraries that the report page attaches, as 'extension/name'.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly int $weight = 0,
    public readonly ?bool $https = NULL,
    public readonly array $libraries = [],
    public readonly ?string $deriver = NULL,
  ) {}

}
