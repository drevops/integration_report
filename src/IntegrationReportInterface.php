<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Integration Report Interface.
 */
interface IntegrationReportInterface {

  /**
   * Returns markup to show below the status table.
   *
   * Scripts go in the 'js' or 'libraries' setting of info(), not in this
   * markup.
   *
   * @return string
   *   The markup, or an empty string for none.
   *
   * @see integration_report.api.php
   */
  public function statusPage(): string;

  /**
   * Callback handler for performing status operations and returning messages.
   *
   * @return array<mixed>
   *   Callback status message.
   *
   * @see integration_report.api.php
   */
  public function callback(): array;

  /**
   * Returns the report settings.
   *
   * The constructor reads these settings into the report properties.
   *
   * @return array<mixed>
   *   The settings, keyed by 'name', 'description', 'js', 'libraries',
   *   'use_callback', 'secure_callback' and 'access'. Missing keys take their
   *   defaults.
   *
   * @see integration_report.api.php
   */
  public function info(): array;

  /**
   * Returns a script that posts the report status to the parent window.
   *
   * The status page loads the script in an iframe. The script posts the
   * status to the parent window, and the status table interprets it.
   *
   * @return string
   *   JavaScript markup that performs a postMessage to the parent window.
   */
  public function menuCallback(): string;

  /**
   * Set name.
   */
  public function setName(string|TranslatableMarkup $name): void;

  /**
   * Get name.
   */
  public function getName(): string|TranslatableMarkup;

  /**
   * Set description.
   */
  public function setDescription(string|TranslatableMarkup $description): void;

  /**
   * Get description.
   */
  public function getDescription(): string|TranslatableMarkup;

  /**
   * Set js.
   */
  public function setJs(string $js_path): void;

  /**
   * Get js.
   *
   * The script runs in a sandboxed frame with an opaque origin, not on the
   * report page.
   */
  public function getJs(): ?string;

  /**
   * Set the libraries that the report page attaches.
   *
   * @param array<int, string> $libraries
   *   Library names, such as 'my_module/my_library'.
   */
  public function setLibraries(array $libraries): void;

  /**
   * Get the libraries that the report page attaches.
   *
   * @return array<int, string>
   *   Library names, such as 'my_module/my_library'.
   */
  public function getLibraries(): array;

  /**
   * Set useCallback.
   */
  public function setUseCallback(bool $use_callback): void;

  /**
   * Get useCallback.
   */
  public function isUseCallback(): bool;

  /**
   * Set SecureCallback.
   */
  public function setSecureCallback(?bool $secure_callback = NULL): void;

  /**
   * Get SecureCallback.
   */
  public function isSecureCallback(): ?bool;

  /**
   * Set access.
   */
  public function setAccess(bool $access): void;

  /**
   * Check whether the status check should be available in this environment.
   *
   * @return bool
   *   Status check availability.
   */
  public function access(): bool;

}
