<?php

declare(strict_types=1);

namespace Drupal\integration_report\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines an integration report plugin.
 *
 * Plugin classes live in the Plugin\IntegrationReport namespace of a module.
 *
 * @see \Drupal\integration_report\IntegrationReportInterface
 * @see \Drupal\integration_report\IntegrationReportPluginManager
 * @see integration_report.api.php
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class IntegrationReport extends Plugin {

  /**
   * Constructs an IntegrationReport attribute.
   *
   * @param string $id
   *   The plugin ID. It appears in the callback URL and the page markup.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The name in the report's row.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   The text under the name.
   * @param int $weight
   *   The row order. Lower weights come first; equal weights sort by label.
   * @param bool $useCallback
   *   Whether the row gets an iframe that runs callback(). If FALSE, the
   *   callback URL returns 404.
   * @param bool|null $secureCallback
   *   Whether the iframe URL uses HTTPS. NULL uses the protocol of the page.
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
    public readonly bool $useCallback = TRUE,
    public readonly ?bool $secureCallback = NULL,
    public readonly array $libraries = [],
    public readonly ?string $deriver = NULL,
  ) {}

}
