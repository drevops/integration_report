<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Builder;

use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Definition\RunOn;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report\Step\StepInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for IntegrationBuilder and CheckBuilder.
 *
 * @covers \Drupal\integration_report\Builder\IntegrationBuilder
 * @covers \Drupal\integration_report\Builder\CheckBuilder
 * @covers \Drupal\integration_report\Definition\CheckDefinition
 * @covers \Drupal\integration_report\Definition\RunOn
 *
 * @group integration_report
 */
#[Group('integration_report')]
class IntegrationBuilderTest extends UnitTestCase {

  /**
   * Test that the builder returns the checks with their settings, in order.
   */
  public function testBuild(): void {
    $reachable = $this->createStep('reachable');
    $auth = $this->createStep('auth');
    $listener = $this->createStep('listener');

    $builder = new IntegrationBuilder();
    $api = $builder->check('api', 'Payments API');
    $this->assertSame($api, $api->description('API description'));
    $this->assertSame($api, $api->step($reachable)->step($auth));
    $this->assertSame($api, $api->slowAfter(500));
    $this->assertSame($api, $api->access(FALSE));

    $builder->check('webhooks', 'Webhooks')->step($listener);

    $checks = $builder->build();
    $this->assertCount(2, $checks);

    $this->assertSame('api', $checks[0]->id);
    $this->assertSame('Payments API', $checks[0]->label);
    $this->assertSame('API description', $checks[0]->description);
    $this->assertSame([$reachable, $auth], $checks[0]->steps);
    $this->assertSame(500, $checks[0]->slowAfter);
    $this->assertFalse($checks[0]->access);

    $this->assertSame('webhooks', $checks[1]->id);
    $this->assertSame('', $checks[1]->description);
    $this->assertSame([$listener], $checks[1]->steps);
    $this->assertSame(CheckDefinition::DEFAULT_SLOW_AFTER, $checks[1]->slowAfter);
    $this->assertTrue($checks[1]->access);
    $this->assertSame(RunOn::Both, $checks[1]->runOn);
  }

  /**
   * Test that a server check runs when its run-on setting says.
   */
  #[DataProvider('dataProviderRunOn')]
  public function testRunOn(RunOn $run_on, bool $on_page, bool $on_schedule): void {
    $check = (new IntegrationBuilder())->check('api', 'API')->step($this->createStep('reachable'));
    $this->assertSame($check, $check->runOn($run_on));

    $definition = $check->build();
    $this->assertSame($run_on, $definition->runOn);
    $this->assertSame($on_page, $definition->runOn->onPage());
    $this->assertSame($on_schedule, $definition->runOn->onSchedule());
  }

  /**
   * Data provider for testRunOn().
   *
   * @return array<string, array{\Drupal\integration_report\Definition\RunOn, bool, bool}>
   *   The setting, and whether the check runs on page load and on the
   *   schedule.
   */
  public static function dataProviderRunOn(): array {
    return [
      'both' => [RunOn::Both, TRUE, TRUE],
      'page' => [RunOn::Page, TRUE, FALSE],
      'schedule' => [RunOn::Schedule, FALSE, TRUE],
    ];
  }

  /**
   * Test that a builder without checks returns none.
   */
  public function testBuildEmpty(): void {
    $this->assertSame([], (new IntegrationBuilder())->build());
  }

  /**
   * Test that a check ID that is invalid or used twice is rejected.
   */
  #[DataProvider('dataProviderInvalidCheckId')]
  public function testInvalidCheckId(string $id, string $message): void {
    $builder = new IntegrationBuilder();
    $builder->check('api', 'API');

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    $builder->check($id, 'Other');
  }

  /**
   * Data provider for testInvalidCheckId().
   *
   * @return array<string, array{string, string}>
   *   The check ID and the expected exception message.
   */
  public static function dataProviderInvalidCheckId(): array {
    return [
      'duplicate' => ['api', 'The integration already has a check with ID "api".'],
      'empty' => ['', 'The check ID "" must contain only lowercase letters, digits and underscores.'],
      'uppercase' => ['Api', 'The check ID "Api" must contain only lowercase letters, digits and underscores.'],
      'slash' => ['api/v2', 'The check ID "api/v2" must contain only lowercase letters, digits and underscores.'],
      'markup' => ['<b>', 'The check ID "<b>" must contain only lowercase letters, digits and underscores.'],
      'trailing newline' => ["api_v2\n", "The check ID \"api_v2\n\" must contain only lowercase letters, digits and underscores."],
    ];
  }

  /**
   * Test that a step ID that is invalid or used twice in a check is rejected.
   */
  #[DataProvider('dataProviderInvalidStepId')]
  public function testInvalidStepId(string $id, string $message): void {
    $check = (new IntegrationBuilder())->check('api', 'API')->step($this->createStep('reachable'));

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    $check->step($this->createStep($id));
  }

  /**
   * Data provider for testInvalidStepId().
   *
   * @return array<string, array{string, string}>
   *   The step ID and the expected exception message.
   */
  public static function dataProviderInvalidStepId(): array {
    return [
      'duplicate' => ['reachable', 'Check "api" already has a step with ID "reachable".'],
      'empty' => ['', 'The step ID "" must contain only lowercase letters, digits and underscores.'],
      'space' => ['two words', 'The step ID "two words" must contain only lowercase letters, digits and underscores.'],
      'trailing newline' => ["answers\n", "The step ID \"answers\n\" must contain only lowercase letters, digits and underscores."],
    ];
  }

  /**
   * Test that the same step ID can be used in 2 checks.
   */
  public function testStepIdUniquePerCheck(): void {
    $builder = new IntegrationBuilder();
    $builder->check('api', 'API')->step($this->createStep('reachable'));
    $builder->check('webhooks', 'Webhooks')->step($this->createStep('reachable'));

    $this->assertCount(2, $builder->build());
  }

  /**
   * Test that a slow threshold under 1 millisecond is rejected.
   */
  #[DataProvider('dataProviderInvalidSlowAfter')]
  public function testInvalidSlowAfter(int $milliseconds): void {
    $check = (new IntegrationBuilder())->check('api', 'API');

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The slow threshold of check "api" must be at least 1 millisecond.');
    $check->slowAfter($milliseconds);
  }

  /**
   * Data provider for testInvalidSlowAfter().
   *
   * @return array<string, array{int}>
   *   The slow threshold.
   */
  public static function dataProviderInvalidSlowAfter(): array {
    return [
      'zero' => [0],
      'negative' => [-5],
    ];
  }

  /**
   * Test that a check without steps can't be built.
   */
  public function testCheckWithoutSteps(): void {
    $builder = new IntegrationBuilder();
    $builder->check('api', 'API');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Check "api" has no steps.');
    $builder->build();
  }

  /**
   * Creates a step that passes.
   *
   * @param string $id
   *   The step ID.
   */
  protected function createStep(string $id): StepInterface {
    return new CallbackStep($id, 'Step ' . $id, static fn(): StepResult => StepResult::pass());
  }

}
