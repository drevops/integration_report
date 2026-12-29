<?php

declare(strict_types=1);

namespace Drupal\integration_report\Runner;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\StepContext;
use Drupal\integration_report\Step\StepInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs the steps of a check in order and times each one.
 */
class CheckRunner implements CheckRunnerInterface {

  use StringTranslationTrait;

  /**
   * Constructs a CheckRunner.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client that steps get when run() receives none.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger for exceptions that steps throw.
   */
  public function __construct(
    protected ClientInterface $httpClient,
    #[Autowire(service: 'logger.channel.integration_report')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function run(CheckDefinition $check, ?ClientInterface $http_client = NULL): CheckResult {
    $context = new StepContext($http_client ?? $this->httpClient);
    $results = [];
    $failed = FALSE;

    foreach ($check->steps as $step) {
      $result = $failed ? StepResult::skipped($this->t('Skipped because an earlier step failed.'))->forStep($step->id(), $step->label(), 0) : $this->runStep($step, $context);
      $failed = $failed || $result->status === ResultStatus::Fail;
      $context = $context->withResult($result);
      $results[] = $result;
    }

    return new CheckResult($check->id, $results, $check->slowAfter, $check->label);
  }

  /**
   * Runs 1 step and times it.
   *
   * @param \Drupal\integration_report\Step\StepInterface $step
   *   The step.
   * @param \Drupal\integration_report\Step\StepContext $context
   *   The context with the results of the earlier steps.
   *
   * @return \Drupal\integration_report\Result\StepResult
   *   The result, with the step ID, label and time.
   */
  protected function runStep(StepInterface $step, StepContext $context): StepResult {
    $start = hrtime(TRUE);

    try {
      $result = $step->run($context);
    }
    catch (\Throwable $exception) {
      // The exception text can hold credentials or response data, so it goes
      // to the log and the report gets a generic message.
      Error::logException($this->logger, $exception);
      $result = StepResult::fail($this->t('The step threw an exception. The site log has the details.'));
    }

    return $result->forStep($step->id(), $step->label(), (int) round((hrtime(TRUE) - $start) / 1e6));
  }

}
