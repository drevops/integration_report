<?php

declare(strict_types=1);

namespace Drupal\integration_report_example;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\integration_report\IntegrationReportBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Example for the IntegrationReport module.
 *
 * @codeCoverageIgnore
 */
class IntegrationReportExample2 extends IntegrationReportBase {

  use StringTranslationTrait;

  /**
   * IntegrationReportExample2 constructor.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \GuzzleHttp\ClientInterface $client
   *   The HTTP client.
   * @param \Drupal\Core\Extension\ModuleExtensionList $extensionList
   *   The module extension list service.
   */
  public function __construct(
    TranslationInterface $translation,
    RendererInterface $renderer,
    protected ClientInterface $client,
    protected ModuleExtensionList $extensionList,
  ) {
    parent::__construct($translation, $renderer);
  }

  /**
   * Define the properties of the status.
   *
   * Required for each report class.
   *
   * @return array<mixed>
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
   *       Whether to use the standard iFrame callback method.
   *   - 'access' (bool, optional - default: TRUE)
   *       Whether the status check is available based on additional custom
   *       conditions such as environment or user permission.
   */
  public function info(): array {
    return [
      'name' => $this->t('Report example 2'),
      'description' => $this->t('Report example 2 description - its script reports a result from a sandboxed frame.'),
      'js' => Url::fromUserInput('/' . $this->extensionList->getPath('integration_report_example') . '/js/integration-report-example.js')->setAbsolute(TRUE)->toString(),
    ];
  }

  /**
   * The callback for running checks and returning responses.
   *
   * Required for each report unless 'use_callback' is set to FALSE in
   * the info declaration.
   *
   * @return array<mixed>
   *   - 'success' (bool, required)
   *       Whether the status check was a success or failure.
   *   - 'messages' (array, required)
   *       A list of string messages to be added to the response information
   *       for the test.
   */
  public function callback(): array {
    // A real report calls its own API client here and builds the result from
    // the response.
    $url = 'http://example.com';

    // An exception here leaves the report row on 'Loading...', so a request
    // that fails returns a failure instead.
    try {
      $response = $this->client->request('GET', $url, ['headers' => ['Accept' => 'text/plain'], 'http_errors' => FALSE]);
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
   * Optional, not required for most status checks.
   *
   * @return string
   *   Markup to be placed in the footer of the table.
   */
  public function statusPage(): string {
    return '<div class="extra-status-markup">Optional footer markup from the Report example 2</div>';
  }

}
