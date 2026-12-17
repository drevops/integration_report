<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ResponseInterface;

/**
 * Base class for steps that request a URL and check the response.
 *
 * Any status code reaches evaluate(). A connection failure fails the step;
 * other request errors reach the check runner as exceptions.
 */
abstract class HttpStepBase extends StepBase {

  /**
   * Constructs the step.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   * @param string $url
   *   The URL to request.
   * @param string $method
   *   The HTTP method.
   */
  public function __construct(
    string $id,
    string|TranslatableMarkup $label,
    protected readonly string $url,
    protected readonly string $method = 'GET',
  ) {
    parent::__construct($id, $label);
  }

  /**
   * {@inheritdoc}
   */
  public function run(StepContext $context): StepResult {
    try {
      $response = $context->http()->request($this->method, $this->url, ['http_errors' => FALSE]);
    }
    catch (ConnectException) {
      return StepResult::fail($this->t('Could not connect to @url.', ['@url' => $this->url]));
    }

    return $this->evaluate($response);
  }

  /**
   * Returns the result for the response.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response.
   */
  abstract protected function evaluate(ResponseInterface $response): StepResult;

}
