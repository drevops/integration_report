<?php

/**
 * @file
 * Api documentation for Integration Report module.
 */

declare(strict_types=1);

namespace Drupal\example_module\Plugin\IntegrationReport;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\IntegrationReport;
use Drupal\integration_report\IntegrationReportBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\Response;

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alter the integration report plugin definitions.
 *
 * @param array<string, array<string, mixed>> $definitions
 *   The definitions, keyed by plugin ID. Each definition holds the properties
 *   of the IntegrationReport attribute, plus 'class' and 'provider'.
 *
 * @see \Drupal\integration_report\Attribute\IntegrationReport
 */
function hook_integration_report_info_alter(array &$definitions): void {
  // Hide a report of another module.
  unset($definitions['other_module_report']);

  // Move a report to the top of the page.
  if (isset($definitions['example_module_api'])) {
    $definitions['example_module_api']['weight'] = -10;
  }
}

/**
 * @} End of "addtogroup hooks".
 */

/**
 * Integration Report Example plugin.
 *
 * Place the class in the Plugin\IntegrationReport namespace of a module, in
 * src/Plugin/IntegrationReport/. The plugin manager finds it by the
 * IntegrationReport attribute, so the class needs no service definition.
 *
 * The attribute takes these properties:
 * - id: (required) The plugin ID. It appears in the callback URL.
 * - label: (required) The name in the report's row.
 * - description: The text under the name.
 * - weight: The row order. Lower weights come first; equal weights sort by
 *   label. Defaults to 0.
 * - useCallback: Whether the row gets an iframe that runs callback(). If
 *   FALSE, the callback URL returns 404. Defaults to TRUE.
 * - secureCallback: Whether the iframe URL uses HTTPS. NULL uses the protocol
 *   of the report page. Defaults to NULL.
 * - libraries: Asset libraries that the report page attaches, as
 *   'extension/name'. Defaults to none.
 * - deriver: A deriver class that makes several reports from 1 class.
 *
 * @codeCoverageIgnore
 */
// phpcs:disable
#[IntegrationReport(
  id: 'example_module_api',
  label: new TranslatableMarkup('Status name'),
  description: new TranslatableMarkup('Status description'),
  weight: 0,
  useCallback: TRUE,
  secureCallback: FALSE,
  libraries: ['example_module/status'],
)]
class ExampleModuleApiReport extends IntegrationReportBase {

  /**
   * Constructs the report.
   *
   * The create() factory of the base class autowires the arguments after the
   * first 3 by their type, so the class needs no create() method.
   *
   * @param array $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ClientInterface $httpClient) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Whether the report is available in this environment.
   *
   * Optional. Defaults to TRUE. If FALSE, the page leaves the report out and
   * the callback URL returns 403.
   *
   * @return bool
   *   The report availability.
   */
  public function access(): bool {
    return TRUE;
  }

  /**
   * The callback for running checks and returning responses.
   *
   * Required for each report unless 'useCallback' is FALSE in the attribute.
   * An exception thrown here is logged, and the row shows a generic failure.
   * Catch the exceptions that the check can throw to show a specific message.
   *
   * @return array
   *   - 'success' (bool, required)
   *      Whether the status check was a success or failure.
   *   - 'messages' (array, optional)
   *      A list of string messages to be added to the response information
   *      for the test.
   *
   * @SuppressWarnings(PHPMD.ElseExpression)
   */
  public function callback(): array {
    $url = 'http://example.com';

    try {
      $response = $this->httpClient->request('GET', $url, ['headers' => ['Accept' => 'text/plain'], 'http_errors' => FALSE]);
    }
    catch (GuzzleException $exception) {
      return [
        'success' => FALSE,
        'messages' => [
          $this->t('@url could not be reached: @message', [
            '@url' => $url,
            '@message' => $exception->getMessage(),
          ]),
        ],
      ];
    }

    $messages = [];

    if ($response->getStatusCode() === Response::HTTP_OK && str_contains($response->getBody()->getContents(), 'domain')) {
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
   * Content to show below the status table.
   *
   * Optional, not required for most status checks. The renderer filters
   * '#markup' with Xss::filterAdmin(). Scripts go in the 'libraries' property
   * of the attribute.
   *
   * @return array
   *   A render array, or an empty array for none.
   */
  public function build(): array {
    return [
      '#markup' => '<div class="extra-status-markup">Optional footer markup</div>',
    ];
  }

}
// phpcs:enable
