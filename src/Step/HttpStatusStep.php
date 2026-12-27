<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;
use Psr\Http\Message\ResponseInterface;

/**
 * A step that passes when a URL answers with the expected status code.
 */
class HttpStatusStep extends HttpStepBase {

  /**
   * Constructs an HttpStatusStep.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   * @param string $url
   *   The URL to request.
   * @param int $expectedStatus
   *   The status code that passes the step.
   * @param string $method
   *   The HTTP method.
   */
  public function __construct(
    string $id,
    string|TranslatableMarkup $label,
    string $url,
    protected readonly int $expectedStatus = 200,
    string $method = 'GET',
  ) {
    parent::__construct($id, $label, $url, $method);
  }

  /**
   * {@inheritdoc}
   */
  protected function evaluate(ResponseInterface $response): StepResult {
    $status = $response->getStatusCode();

    if ($status === $this->expectedStatus) {
      return StepResult::pass($this->t('@url answered with HTTP @status.', [
        '@url' => $this->displayUrl(),
        '@status' => $status,
      ]), $response);
    }

    return StepResult::fail($this->t('@url answered with HTTP @status instead of @expected.', [
      '@url' => $this->displayUrl(),
      '@status' => $status,
      '@expected' => $this->expectedStatus,
    ]));
  }

  /**
   * {@inheritdoc}
   */
  protected function evaluateOversized(ResponseInterface $response): StepResult {
    return $this->evaluate($response);
  }

}
