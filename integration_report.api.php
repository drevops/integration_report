<?php

/**
 * @file
 * Api documentation for Integration Report module.
 */

declare(strict_types=1);

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\integration_report\IntegrationReportBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Integration Report Example class.
 *
 * The Integration Report Manager will collect and instantiate this class.
 *
 * Register the class as a module service with the services that the
 * constructor takes, and with this tag:
 *
 * @code
 * arguments: ['@string_translation', '@renderer', '@http_client', '@extension.list.module']
 * tags:
 *   - { name: integration_report }
 * @endcode
 *
 * @codeCoverageIgnore
 */
// phpcs:disable
class MyModuleExampleIntegrationReport extends IntegrationReportBase {

  /**
   * Constructs the report.
   *
   * The parent constructor calls info(), so the services that info() uses
   * are promoted properties, which are set before it runs.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\Core\Extension\ModuleExtensionList $extensionList
   *   The module extension list service.
   */
  public function __construct(
    TranslationInterface $translation,
    RendererInterface $renderer,
    protected ClientInterface $httpClient,
    protected ModuleExtensionList $extensionList,
  ) {
    parent::__construct($translation, $renderer);
  }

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
   *       The URL of a script that runs in a sandboxed frame with an opaque
   *       origin. The script reports a result for the row with
   *       IntegrationReport.report(success, messages).
   *   - 'libraries' (string[], optional)
   *       Libraries that the report page attaches, for scripts from the
   *       site's own codebase that need the report page.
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
      'js' => '/' . $this->extensionList->getPath('example_module') . '/status/example-module-status.js',
      'libraries' => ['example_module/status'],
      'secure_callback' => FALSE,
      'use_callback' => TRUE,
      'access' => TRUE,
    ];
  }

  /**
   * The callback for running checks and returning responses.
   *
   * Required for each report unless 'use_callback' is set to FALSE in
   * the info declaration. An exception thrown here leaves the report row on
   * 'Loading...', so catch the exceptions that the check can throw and
   * return a failure instead.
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
   * Add any extra markup to the footer of the status table.
   *
   * Optional, not required for most status checks. Scripts go in the 'js'
   * or 'libraries' setting of info(), not in this markup.
   *
   * @return string
   *   Markup to be placed in the footer of the table.
   */
  public function statusPage(): string {
    return '<div class="extra-status-markup">Optional footer markup</div>';
  }

}
// phpcs:enable
