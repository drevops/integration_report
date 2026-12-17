<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\Definition\CheckDefinition;

/**
 * Integration plugin: 1 outside system that the site depends on.
 *
 * An integration defines its checks in define(). Each check runs its steps in
 * order, and each step returns 1 result.
 *
 * @see \Drupal\integration_report\Attribute\Integration
 * @see \Drupal\integration_report\IntegrationBase
 * @see integration_report.api.php
 */
interface IntegrationInterface extends PluginInspectionInterface {

  /**
   * Returns the name of the integration on the report page.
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
   * Returns whether the check frame URLs use HTTPS.
   *
   * @return bool|null
   *   TRUE for HTTPS, FALSE for HTTP, NULL for the protocol of the page.
   */
  public function usesHttps(): ?bool;

  /**
   * Returns whether the integration is available in this environment.
   *
   * The report page leaves out an integration without access, and its check
   * URLs return 403.
   */
  public function access(): bool;

  /**
   * Defines the checks of the integration.
   *
   * @param \Drupal\integration_report\Builder\IntegrationBuilder $integration
   *   The builder that collects the checks.
   */
  public function define(IntegrationBuilder $integration): void;

  /**
   * Returns the checks that define() adds, in the order it adds them.
   *
   * @return list<\Drupal\integration_report\Definition\CheckDefinition>
   *   The checks.
   */
  public function getChecks(): array;

  /**
   * Returns a single check.
   *
   * @param string $id
   *   The check ID.
   *
   * @return \Drupal\integration_report\Definition\CheckDefinition|null
   *   The check, or NULL when the integration has no such check.
   */
  public function getCheck(string $id): ?CheckDefinition;

  /**
   * Returns content to show below the status table.
   *
   * @return array<mixed>
   *   A render array, or an empty array for none.
   */
  public function build(): array;

}
