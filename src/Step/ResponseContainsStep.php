<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;
use Psr\Http\Message\ResponseInterface;

/**
 * A step that passes when a URL answers with a body that contains a text.
 */
class ResponseContainsStep extends HttpStepBase {

  /**
   * Constructs a ResponseContainsStep.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   * @param string $url
   *   The URL to request.
   * @param string $text
   *   The text that the response body must contain.
   * @param string $method
   *   The HTTP method.
   */
  public function __construct(
    string $id,
    string|TranslatableMarkup $label,
    string $url,
    protected readonly string $text,
    string $method = 'GET',
  ) {
    parent::__construct($id, $label, $url, $method);
  }

  /**
   * {@inheritdoc}
   */
  protected function evaluate(ResponseInterface $response): StepResult {
    $body = (string) $response->getBody();

    if (str_contains($body, $this->text)) {
      return StepResult::pass($this->t('@url answered with the expected text.', ['@url' => $this->displayUrl()]), $body);
    }

    return StepResult::fail($this->t('@url answered without the expected text.', ['@url' => $this->displayUrl()]));
  }

}
