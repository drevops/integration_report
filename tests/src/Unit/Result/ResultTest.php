<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Result;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the step, check and integration results.
 *
 * @covers \Drupal\integration_report\Result\ResultStatus
 * @covers \Drupal\integration_report\Result\StepResult
 * @covers \Drupal\integration_report\Result\CheckResult
 * @covers \Drupal\integration_report\Result\IntegrationResult
 *
 * @group integration_report
 */
#[Group('integration_report')]
class ResultTest extends UnitTestCase {

  /**
   * Test that worst() returns the worst status.
   *
   * @param list<\Drupal\integration_report\Result\ResultStatus> $statuses
   *   The statuses.
   * @param \Drupal\integration_report\Result\ResultStatus $expected
   *   The expected worst status.
   */
  #[DataProvider('dataProviderWorst')]
  public function testWorst(array $statuses, ResultStatus $expected): void {
    $this->assertSame($expected, ResultStatus::worst(...$statuses));
  }

  /**
   * Data provider for testWorst().
   *
   * @return array<string, array{list<\Drupal\integration_report\Result\ResultStatus>, \Drupal\integration_report\Result\ResultStatus}>
   *   The statuses and the expected worst status.
   */
  public static function dataProviderWorst(): array {
    return [
      'none' => [[], ResultStatus::Pass],
      'pass' => [[ResultStatus::Pass, ResultStatus::Pass], ResultStatus::Pass],
      'skipped beats pass' => [[ResultStatus::Pass, ResultStatus::Skipped], ResultStatus::Skipped],
      'slow beats skipped' => [[ResultStatus::Skipped, ResultStatus::Slow, ResultStatus::Pass], ResultStatus::Slow],
      'fail beats all' => [[ResultStatus::Slow, ResultStatus::Fail, ResultStatus::Pass, ResultStatus::Skipped], ResultStatus::Fail],
      'order does not matter' => [[ResultStatus::Fail, ResultStatus::Pass], ResultStatus::Fail],
    ];
  }

  /**
   * Test the text of each status.
   *
   * @param \Drupal\integration_report\Result\ResultStatus $status
   *   The status.
   * @param string $expected
   *   The expected text.
   */
  #[DataProvider('dataProviderLabel')]
  public function testLabel(ResultStatus $status, string $expected): void {
    $this->assertSame($expected, $status->label()->getUntranslatedString());
  }

  /**
   * Data provider for testLabel().
   *
   * @return array<string, array{\Drupal\integration_report\Result\ResultStatus, string}>
   *   The status and the expected text.
   */
  public static function dataProviderLabel(): array {
    return [
      'pass' => [ResultStatus::Pass, 'OK'],
      'slow' => [ResultStatus::Slow, 'SLOW'],
      'fail' => [ResultStatus::Fail, 'FAIL'],
      'skipped' => [ResultStatus::Skipped, 'Not run'],
    ];
  }

  /**
   * Test the named constructors and forStep() of StepResult.
   */
  public function testStepResult(): void {
    $markup = Markup::create('<em>ok</em>');
    $value = new \stdClass();

    $pass = StepResult::pass($markup, $value);
    $this->assertSame(ResultStatus::Pass, $pass->status);
    $this->assertSame($markup, $pass->message);
    $this->assertSame($value, $pass->value);
    $this->assertSame(0, $pass->time);
    $this->assertSame('', $pass->stepId);
    $this->assertSame('', $pass->stepLabel);
    $this->assertTrue($pass->passed());

    $fail = StepResult::fail('Broken.');
    $this->assertSame(ResultStatus::Fail, $fail->status);
    $this->assertSame('Broken.', $fail->message);
    $this->assertNull($fail->value);
    $this->assertFalse($fail->passed());

    $skipped = StepResult::skipped();
    $this->assertSame(ResultStatus::Skipped, $skipped->status);
    $this->assertNull($skipped->message);
    $this->assertFalse($skipped->passed());

    $for_step = $pass->forStep('reachable', 'API answers', 25);
    $this->assertNotSame($pass, $for_step);
    $this->assertSame(ResultStatus::Pass, $for_step->status);
    $this->assertSame($markup, $for_step->message);
    $this->assertSame($value, $for_step->value);
    $this->assertSame(25, $for_step->time);
    $this->assertSame('reachable', $for_step->stepId);
    $this->assertSame('API answers', $for_step->stepLabel);
    $this->assertSame(0, $pass->time, 'forStep() leaves the original unchanged.');

    $this->assertSame(0, StepResult::pass()->forStep('a', 'A', -3)->time, 'A negative time becomes 0.');
  }

  /**
   * Test the status and the time of CheckResult.
   *
   * @param list<\Drupal\integration_report\Result\StepResult> $step_results
   *   The step results.
   * @param int $slow_after
   *   The slow threshold.
   * @param \Drupal\integration_report\Result\ResultStatus $expected_status
   *   The expected status.
   * @param int $expected_time
   *   The expected total time.
   * @param string|null $expected_failed_step
   *   The ID of the expected failed step, or NULL for none.
   */
  #[DataProvider('dataProviderCheckResult')]
  public function testCheckResult(array $step_results, int $slow_after, ResultStatus $expected_status, int $expected_time, ?string $expected_failed_step): void {
    $result = new CheckResult('api', $step_results, $slow_after);

    $this->assertSame('api', $result->checkId);
    $this->assertSame('', $result->label);
    $this->assertSame($step_results, $result->stepResults);
    $this->assertSame($expected_status, $result->status());
    $this->assertSame($expected_time, $result->time());
    $this->assertSame($step_results !== [], $result->ran());
    $this->assertSame($expected_failed_step, $result->failedStep()?->stepId);
  }

  /**
   * Data provider for testCheckResult().
   *
   * @return array<string, array{list<\Drupal\integration_report\Result\StepResult>, int, \Drupal\integration_report\Result\ResultStatus, int, string|null}>
   *   Step results, the slow threshold, the expected status, time and failed
   *   step ID.
   */
  public static function dataProviderCheckResult(): array {
    return [
      'not run' => [[], 100, ResultStatus::Skipped, 0, NULL],
      'all pass' => [[StepResult::pass()->forStep('a', 'A', 30), StepResult::pass()->forStep('b', 'B', 20)], 100, ResultStatus::Pass, 50, NULL],
      'just under slow' => [[StepResult::pass()->forStep('a', 'A', 99)], 100, ResultStatus::Pass, 99, NULL],
      'at slow threshold' => [[StepResult::pass()->forStep('a', 'A', 60), StepResult::pass()->forStep('b', 'B', 40)], 100, ResultStatus::Slow, 100, NULL],
      'failed step' => [[StepResult::pass()->forStep('a', 'A', 1), StepResult::fail()->forStep('b', 'B', 1), StepResult::skipped()->forStep('c', 'C', 0)], 100, ResultStatus::Fail, 2, 'b'],
      'first of 2 failures' => [[StepResult::fail()->forStep('a', 'A', 1), StepResult::fail()->forStep('b', 'B', 1)], 100, ResultStatus::Fail, 2, 'a'],
      'failed and slow' => [[StepResult::fail()->forStep('a', 'A', 500)], 100, ResultStatus::Fail, 500, 'a'],
      'skipped by the step' => [[StepResult::skipped()->forStep('a', 'A', 1)], 100, ResultStatus::Pass, 1, NULL],
    ];
  }

  /**
   * Test that withoutValues() drops only the values of the step results.
   */
  public function testCheckResultWithoutValues(): void {
    $result = new CheckResult('api', [
      StepResult::pass('Fine.', 'large body')->forStep('a', 'A', 30),
      StepResult::fail('Broken.')->forStep('b', 'B', 20),
    ], 100, 'API');

    $this->assertEquals(new CheckResult('api', [
      StepResult::pass('Fine.')->forStep('a', 'A', 30),
      StepResult::fail('Broken.')->forStep('b', 'B', 20),
    ], 100, 'API'), $result->withoutValues());
    $this->assertSame('large body', $result->stepResults[0]->value, 'withoutValues() leaves the original unchanged.');
  }

  /**
   * Test that IntegrationResult reports the worst check status.
   */
  public function testIntegrationResult(): void {
    $pass = new CheckResult('api', [StepResult::pass()->forStep('a', 'A', 1)], 100, 'API');
    $slow = new CheckResult('webhooks', [StepResult::pass()->forStep('a', 'A', 200)], 100);
    $fail = new CheckResult('checkout', [StepResult::fail()->forStep('a', 'A', 1)], 100);
    $not_run = new CheckResult('browser', [], 100);

    $this->assertSame('API', $pass->label);
    $this->assertSame(ResultStatus::Pass, (new IntegrationResult('stripe', []))->status());
    $this->assertSame(ResultStatus::Pass, (new IntegrationResult('stripe', [$pass]))->status());
    $this->assertSame(ResultStatus::Skipped, (new IntegrationResult('stripe', [$pass, $not_run]))->status());
    $this->assertSame(ResultStatus::Slow, (new IntegrationResult('stripe', [$pass, $slow, $not_run]))->status());

    $result = new IntegrationResult('stripe', [$pass, $fail, $slow], 'Stripe');
    $this->assertSame('stripe', $result->integrationId);
    $this->assertSame('Stripe', $result->label);
    $this->assertSame([$pass, $fail, $slow], $result->checkResults);
    $this->assertSame(ResultStatus::Fail, $result->status());
    $this->assertSame('', (new IntegrationResult('stripe', []))->label);
  }

  /**
   * Test that plainMessage() returns the message as plain text.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message.
   * @param string $expected
   *   The expected plain text.
   */
  #[DataProvider('dataProviderPlainMessage')]
  public function testPlainMessage(string|MarkupInterface|null $message, string $expected): void {
    $this->assertSame($expected, StepResult::fail($message)->plainMessage());
  }

  /**
   * Data provider for testPlainMessage().
   *
   * @return array<string, array{string|\Drupal\Component\Render\MarkupInterface|null, string}>
   *   The message and the expected plain text.
   */
  public static function dataProviderPlainMessage(): array {
    return [
      'none' => [NULL, ''],
      'empty' => ['', ''],
      'string stays as is' => ['1 < 2 & <b>bold</b>', '1 < 2 & <b>bold</b>'],
      'markup loses tags' => [Markup::create('<em>Denied</em> &amp; logged'), 'Denied & logged'],
      'markup is trimmed' => [Markup::create(' <p>Text</p> '), 'Text'],
    ];
  }

  /**
   * Test that shortMessage() cuts a long message.
   *
   * @param string|\Drupal\Component\Render\MarkupInterface|null $message
   *   The message.
   * @param string $expected
   *   The expected text.
   */
  #[DataProvider('dataProviderShortMessage')]
  public function testShortMessage(string|MarkupInterface|null $message, string $expected): void {
    $this->assertSame($expected, StepResult::fail($message)->shortMessage());
  }

  /**
   * Data provider for testShortMessage().
   *
   * @return array<string, array{string|\Drupal\Component\Render\MarkupInterface|null, string}>
   *   The message and the expected text.
   */
  public static function dataProviderShortMessage(): array {
    $limit = StepResult::MAX_SHORT_MESSAGE_LENGTH;

    return [
      'none' => [NULL, ''],
      'markup' => [Markup::create('<em>Denied</em> &amp; logged'), 'Denied & logged'],
      'at the limit' => [str_repeat('é', $limit), str_repeat('é', $limit)],
      'over the limit' => [str_repeat('é', $limit + 1), str_repeat('é', $limit - 1) . '…'],
    ];
  }

}
