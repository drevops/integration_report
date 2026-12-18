<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Runner;

use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Runner\CheckRunner;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report\Step\StepContext;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests for the CheckRunner.
 *
 * @covers \Drupal\integration_report\Runner\CheckRunner
 *
 * @group integration_report
 */
#[Group('integration_report')]
class CheckRunnerTest extends UnitTestCase {

  /**
   * The HTTP client given to the runner.
   */
  protected ClientInterface&MockObject $httpClient;

  /**
   * The logger given to the runner.
   */
  protected LoggerInterface&MockObject $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->httpClient = $this->createMock(ClientInterface::class);
    $this->logger = $this->createMock(LoggerInterface::class);
  }

  /**
   * Test that steps run in order with the results of earlier steps.
   */
  public function testRunsStepsInOrder(): void {
    $order = [];

    $token = new CallbackStep('token', 'Token created', function (StepContext $context) use (&$order): StepResult {
      $order[] = 'token';
      $this->assertSame($this->httpClient, $context->http());
      $this->assertNull($context->result('token'));

      return StepResult::pass('Created.', 'tok_123');
    });
    $verify = new CallbackStep('verify', 'Token verified', function (StepContext $context) use (&$order): StepResult {
      $order[] = 'verify';
      $this->assertSame('tok_123', $context->value('token'));

      return StepResult::pass('Verified.');
    });

    $result = $this->createRunner()->run(new CheckDefinition('payments', 'Payments', '', [$token, $verify], 60000));

    $this->assertSame(['token', 'verify'], $order);
    $this->assertSame('payments', $result->checkId);
    $this->assertSame(60000, $result->slowAfter);
    $this->assertSame(ResultStatus::Pass, $result->status());
    $this->assertCount(2, $result->stepResults);
    $this->assertSame('token', $result->stepResults[0]->stepId);
    $this->assertSame('Token created', $result->stepResults[0]->stepLabel);
    $this->assertSame('Created.', $result->stepResults[0]->message);
    $this->assertSame('verify', $result->stepResults[1]->stepId);
    $this->assertGreaterThanOrEqual(0, $result->stepResults[1]->time);
  }

  /**
   * Test that the result carries the check label and a given HTTP client.
   */
  public function testLabelAndHttpClient(): void {
    $client = $this->createMock(ClientInterface::class);
    $step = new CallbackStep('client', 'Client', function (StepContext $context) use ($client): StepResult {
      $this->assertSame($client, $context->http());

      return StepResult::pass();
    });

    $result = $this->createRunner()->run(new CheckDefinition('payments', 'Payments', '', [$step]), $client);

    $this->assertSame('Payments', $result->label);
    $this->assertSame(ResultStatus::Pass, $result->status());
  }

  /**
   * Test that steps after a failure are skipped and don't run.
   */
  public function testSkipsStepsAfterFailure(): void {
    $later = new CallbackStep('later', 'Later step', function (): StepResult {
      $this->fail('A step after a failure ran.');
    });

    $result = $this->createRunner()->run(new CheckDefinition('api', 'API', '', [
      new CallbackStep('first', 'First', static fn(): StepResult => StepResult::pass()),
      new CallbackStep('broken', 'Broken', static fn(): StepResult => StepResult::fail('Broken.')),
      $later,
      new CallbackStep('last', 'Last', static fn(): StepResult => StepResult::pass()),
    ]));

    $this->assertSame(ResultStatus::Fail, $result->status());
    $this->assertSame([ResultStatus::Pass, ResultStatus::Fail, ResultStatus::Skipped, ResultStatus::Skipped], array_map(static fn(StepResult $step_result): ResultStatus => $step_result->status, $result->stepResults));
    $this->assertSame('later', $result->stepResults[2]->stepId);
    $this->assertSame('Later step', $result->stepResults[2]->stepLabel);
    $this->assertSame('Skipped because an earlier step failed.', (string) $result->stepResults[2]->message);
    $this->assertSame(0, $result->stepResults[2]->time);
  }

  /**
   * Test that a step that skips itself does not stop the check.
   */
  public function testStepSkippedByItself(): void {
    $result = $this->createRunner()->run(new CheckDefinition('api', 'API', '', [
      new CallbackStep('optional', 'Optional', static fn(): StepResult => StepResult::skipped('Not configured.')),
      new CallbackStep('next', 'Next', static fn(): StepResult => StepResult::pass()),
    ]));

    $this->assertSame(ResultStatus::Pass, $result->status());
    $this->assertSame(ResultStatus::Skipped, $result->stepResults[0]->status);
    $this->assertSame('Not configured.', $result->stepResults[0]->message);
    $this->assertSame(ResultStatus::Pass, $result->stepResults[1]->status);
  }

  /**
   * Test that an exception fails the step and goes to the log only.
   */
  public function testExceptionFailsStep(): void {
    $this->logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, $this->anything(), $this->callback(static fn(array $context): bool => $context['@message'] === 'Token abc123 rejected'));

    $result = $this->createRunner()->run(new CheckDefinition('api', 'API', '', [
      new CallbackStep('auth', 'Key accepted', static fn(): StepResult => throw new \RuntimeException('Token abc123 rejected')),
      new CallbackStep('next', 'Next', static fn(): StepResult => StepResult::pass()),
    ]));

    $this->assertSame(ResultStatus::Fail, $result->status());
    $this->assertSame(ResultStatus::Fail, $result->stepResults[0]->status);
    $this->assertSame('auth', $result->stepResults[0]->stepId);
    $this->assertSame('The step threw an exception. The site log has the details.', (string) $result->stepResults[0]->message);
    $this->assertStringNotContainsString('abc123', (string) $result->stepResults[0]->message);
    $this->assertSame(ResultStatus::Skipped, $result->stepResults[1]->status);
  }

  /**
   * Test that a step taking longer than the threshold makes the check slow.
   */
  public function testSlowCheck(): void {
    $result = $this->createRunner()->run(new CheckDefinition('api', 'API', '', [
      new CallbackStep('wait', 'Wait', static function (): StepResult {
        usleep(5000);

        return StepResult::pass();
      }),
    ], 1));

    $this->assertGreaterThanOrEqual(1, $result->time());
    $this->assertSame(ResultStatus::Slow, $result->status());
  }

  /**
   * Creates the runner with the mock HTTP client and logger.
   */
  protected function createRunner(): CheckRunner {
    return new CheckRunner($this->httpClient, $this->logger);
  }

}
