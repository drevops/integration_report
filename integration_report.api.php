<?php

/**
 * @file
 * Api documentation for Integration Report module.
 */

declare(strict_types=1);

use Drupal\integration_report\IntegrationReportBase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Integration Report Example class.
 *
 * The Integration Report Manager will collect and instantiate this class.
 *
 * Register the class as a module service with this tag:
 *
 * @code
 * tags:
 *   - { name: integration_report }
 * @endcode
 *
 * @codeCoverageIgnore
 */
// phpcs:disable
class MyModuleExampleIntegrationReport extends IntegrationReportBase {

  /**
   * Define the properties of the status.
   *
   * Required for each report class.
   *
   * @return array
   *   An array defining the status with the keys:
   *   - 'name' (string, required)
   *       The name of the status being checked.
   *   - 'description' (string, required)
   *       The description of the status being checked.
   *   - 'js' (string, optional)
   *       A javascript helper file to include on the status page.
   *   - 'secure_callback' (bool|null, optional - default: NULL)
   *       Whether the status callback needs to be performed over https.
   *       NULL uses the protocol of the status page.
   *   - 'use_callback' (bool, optional - default: TRUE)
   *       Whether to use the standard iFrame callback method. If FALSE, the
   *       callback URL returns 404.
   *   - 'access' (bool, optional - default: TRUE)
   *       Whether the status check is available based on additional custom
   *       conditions such as environment or user permission. If FALSE, the
   *       callback URL returns 403.
   */
  public function info(): array {
    return [
      // Required parameters:
      'name' => $this->t('Status name'),
      'description' => $this->t('Status description'),
      // Optional parameters:
      'js' => \Drupal::service('extension.list.module')->getPath('example_module') . '/status/example-module-status.js',
      'secure_callback' => FALSE,
      'use_callback' => TRUE,
      'access' => TRUE,
    ];
  }

  /**
   * The callback for running checks and returning responses.
   *
   * Required for each report unless 'use_callback' is set to FALSE in
   * the info declaration.
   *
   * @return array
   *   - 'success' (bool, required)
   *      Whether the status check was a success or failure.
   *   - 'messages' (array, required)
   *      A list of string messages to be added to the response information
   *       for the test.
   *
   * @SuppressWarnings(PHPMD.ElseExpression)
   */
  public function callback(): array {
    $url = 'http://example.com';
    $response = \Drupal::httpClient()->get($url, ['headers' => ['Accept' => 'text/plain']]);
    $messages = [];

    if ($response->getStatusCode() == Response::HTTP_OK && str_contains($response->getBody()->getContents(), 'domain')) {
      $success = TRUE;
      $messages[] = $this->t('@url was retrieved successfully.', [
        '@url' => $url,
      ]);
    }
    else {
      $success = FALSE;
      $messages[] = $this->t('@url was not retrieved successfully.', [
        '@url' => $url,
      ]);
    }

    return [
      'success' => $success,
      'messages' => $messages,
    ];
  }

  /**
   * Add any extra markup or javascript to the footer of the status table.
   *
   * Optional, not required for most status checks.
   *
   * @return string
   *   Markup to be placed in the footer of the table.
   */
  public function statusPage(): string {
    return '<div class="extra-status-markup">Optional footer markup</div>';
  }

}
// phpcs:enable
