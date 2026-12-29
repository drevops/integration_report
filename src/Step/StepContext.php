<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\integration_report\Result\StepResult;
use GuzzleHttp\ClientInterface;

/**
 * What a step can use while it runs.
 *
 * Gives a step the HTTP client and the results of the earlier steps of the
 * same check.
 */
final readonly class StepContext {

  /**
   * Constructs a StepContext.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client for the requests of the step.
   * @param array<string, \Drupal\integration_report\Result\StepResult> $results
   *   The results of the earlier steps of the check, keyed by step ID.
   */
  public function __construct(
    protected ClientInterface $httpClient,
    protected array $results = [],
  ) {}

  /**
   * Returns the HTTP client for the requests of the step.
   */
  public function http(): ClientInterface {
    return $this->httpClient;
  }

  /**
   * Returns the result of an earlier step of the check.
   *
   * @param string $step_id
   *   The ID of the earlier step.
   *
   * @return \Drupal\integration_report\Result\StepResult|null
   *   The result, or NULL when no earlier step has this ID.
   */
  public function result(string $step_id): ?StepResult {
    return $this->results[$step_id] ?? NULL;
  }

  /**
   * Returns the value that an earlier step passed on with its result.
   *
   * @param string $step_id
   *   The ID of the earlier step.
   *
   * @return mixed
   *   The value, or NULL when the step has none or did not run.
   */
  public function value(string $step_id): mixed {
    return $this->result($step_id)?->value;
  }

  /**
   * Returns a copy that also holds the result of a step that just ran.
   *
   * @param \Drupal\integration_report\Result\StepResult $result
   *   The result, with its step ID.
   */
  public function withResult(StepResult $result): self {
    return new self($this->httpClient, [$result->stepId => $result] + $this->results);
  }

}
