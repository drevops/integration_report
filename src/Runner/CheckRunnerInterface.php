<?php

declare(strict_types=1);

namespace Drupal\integration_report\Runner;

use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Result\CheckResult;
use GuzzleHttp\ClientInterface;

/**
 * Runs the steps of a check.
 */
interface CheckRunnerInterface {

  /**
   * Runs the steps of a check in order.
   *
   * Each step runs with the results of the earlier steps. After a step fails,
   * the remaining steps are skipped.
   *
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The check.
   * @param \GuzzleHttp\ClientInterface|null $http_client
   *   The HTTP client that the steps get, or NULL for the site's client.
   *
   * @return \Drupal\integration_report\Result\CheckResult
   *   The results of every step, including the skipped ones.
   */
  public function run(CheckDefinition $check, ?ClientInterface $http_client = NULL): CheckResult;

}
