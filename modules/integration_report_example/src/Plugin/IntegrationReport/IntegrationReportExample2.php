<?php

declare(strict_types=1);

namespace Drupal\integration_report_example\Plugin\IntegrationReport;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\IntegrationReport;
use Drupal\integration_report\IntegrationReportBase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Example for the IntegrationReport module.
 *
 * @codeCoverageIgnore
 */
#[IntegrationReport(
  id: 'integration_report_example_2',
  label: new TranslatableMarkup('Report example 2'),
  description: new TranslatableMarkup('Report example 2 description - open browser developer tools and assert that the test string was posted.'),
  weight: 1,
  libraries: ['integration_report_example/example'],
)]
class IntegrationReportExample2 extends IntegrationReportBase {

  /**
   * Constructs the report.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \GuzzleHttp\ClientInterface $client
   *   The HTTP client, autowired by type.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition, protected ClientInterface $client) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function callback(): array {
    // A real report calls its own API client here and builds the result from
    // the response.
    $url = 'http://example.com';

    // Catching the request exception gives the row a specific message instead
    // of the generic one for an uncaught exception.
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
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#markup' => '<div class="extra-status-markup">Optional footer markup from the Report example 2</div>',
    ];
  }

}
