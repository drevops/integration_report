<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Integration report plugin.
 *
 * @see \Drupal\integration_report\Attribute\IntegrationReport
 * @see \Drupal\integration_report\IntegrationReportBase
 * @see integration_report.api.php
 */
interface IntegrationReportInterface extends PluginInspectionInterface {

  /**
   * Returns the name in the report's row.
   */
  public function label(): string|TranslatableMarkup;

  /**
   * Returns the text under the name.
   */
  public function getDescription(): string|TranslatableMarkup;

  /**
   * Returns the asset libraries that the report page attaches.
   *
   * @return string[]
   *   Library names, as 'extension/name'.
   */
  public function getLibraries(): array;

  /**
   * Returns whether the row gets an iframe that runs callback().
   */
  public function usesCallback(): bool;

  /**
   * Returns whether the iframe URL uses HTTPS.
   *
   * @return bool|null
   *   TRUE for HTTPS, FALSE for HTTP, NULL for the protocol of the page.
   */
  public function isSecureCallback(): ?bool;

  /**
   * Returns whether the report is available in this environment.
   *
   * The report page leaves out a report without access, and its callback URL
   * returns 403.
   */
  public function access(): bool;

  /**
   * Runs the check.
   *
   * The report page runs this in an iframe. An exception thrown here is
   * logged, and the row shows a failure.
   *
   * @return array{success: bool, messages?: array<string|\Drupal\Component\Render\MarkupInterface>}
   *   The result, with the keys:
   *   - success: whether the check passed.
   *   - messages: (optional) strings or markup for the row.
   */
  public function callback(): array;

  /**
   * Returns content to show below the status table.
   *
   * @return array<mixed>
   *   A render array, or an empty array for none.
   */
  public function build(): array;

}
