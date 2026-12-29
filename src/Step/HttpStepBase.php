<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Result\StepResult;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;

/**
 * Base class for steps that request a URL and check the response.
 *
 * Any status code reaches evaluate(), and a response over the size limit
 * reaches evaluateOversized(). A connection failure fails the step; other
 * request errors reach the check runner as exceptions.
 */
abstract class HttpStepBase extends StepBase {

  /**
   * The largest response body that a step accepts, in decoded bytes.
   */
  const int MAX_BODY_SIZE = 10485760;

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
    $body = new LimitedBodyStream(static::MAX_BODY_SIZE);
    $last_response = NULL;
    $options = [
      'http_errors' => FALSE,
      'sink' => $body,
      // A streamed response bypasses the sink.
      'stream' => FALSE,
      // Every response of a redirect chain is written to the same sink.
      'on_headers' => static function (ResponseInterface $response) use ($body, &$last_response): void {
        $body->reset();
        $last_response = $response;
      },
    ];

    try {
      $last_response = $context->http()->request($this->method, $this->url, $options);
    }
    catch (ConnectException) {
      return StepResult::fail($this->t('Could not connect to @url.', ['@url' => $this->displayUrl()]));
    }
    catch (GuzzleException $exception) {
      if (!$body->isExceeded() || !$last_response instanceof ResponseInterface) {
        throw $exception;
      }
    }

    return $body->isExceeded() ? $this->evaluateOversized($last_response->withBody(Utils::streamFor(''))) : $this->evaluate($last_response);
  }

  /**
   * Returns the result for a response whose body is over the size limit.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response, with an empty body.
   */
  protected function evaluateOversized(ResponseInterface $response): StepResult {
    return StepResult::fail($this->t('@url answered with more than @limit MB.', [
      '@url' => $this->displayUrl(),
      '@limit' => static::MAX_BODY_SIZE / 1048576,
    ]));
  }

  /**
   * Returns the result for the response.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response.
   */
  abstract protected function evaluate(ResponseInterface $response): StepResult;

  /**
   * Returns the URL for a message, without the credentials it can hold.
   *
   * The user info is removed, and each value of the query string is replaced.
   */
  protected function displayUrl(): string {
    $url = (string) preg_replace('~^((?:[a-z][a-z0-9+.-]*:)?//)[^/?#]*@~i', '$1', $this->url);

    return (string) preg_replace_callback('~\?([^#]+)~', static function (array $matches): string {
      $parameters = array_map(static fn(string $parameter): string => str_contains($parameter, '=') ? strstr($parameter, '=', TRUE) . '=***' : '***', explode('&', $matches[1]));

      return '?' . implode('&', $parameters);
    }, $url, 1);
  }

}
