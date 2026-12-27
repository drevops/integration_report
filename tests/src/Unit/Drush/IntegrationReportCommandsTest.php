<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Drush;

use Drupal\Core\Render\Markup;
use Drupal\integration_report\Drush\Commands\IntegrationReportCommands;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Schedule\RunInProgressException;
use Drupal\integration_report\Schedule\ScheduledRunnerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Tests for the Drush commands.
 *
 * @covers \Drupal\integration_report\Drush\Commands\IntegrationReportCommands
 *
 * @group integration_report
 */
#[Group('integration_report')]
class IntegrationReportCommandsTest extends UnitTestCase {

  /**
   * Test that the run command prints 1 row per check.
   */
  public function testRun(): void {
    $report = new Report(1000, [
      new IntegrationResult('stripe', [
        new CheckResult('api', [StepResult::pass()->forStep('a', 'API answers', 30)], 100, 'Payments API'),
        new CheckResult('webhooks', [StepResult::pass()->forStep('a', 'Endpoint answers', 150)], 100, 'Webhooks'),
        new CheckResult('checkout', [], 100, 'Checkout'),
      ], 'Stripe'),
      new IntegrationResult('sso', [
        new CheckResult('login', [StepResult::pass()->forStep('a', 'Page', 5), StepResult::fail('Timed out.')->forStep('b', 'Login form', 7)], 100, 'Login'),
        new CheckResult('logout', [StepResult::fail(Markup::create('<em>HTTP 500</em>'))->forStep('a', 'Logout', 3)], 100, 'Logout'),
        new CheckResult('token', [StepResult::fail()->forStep('a', 'Token issued', 2)], 100, 'Token'),
        new CheckResult('escape', [StepResult::fail("Red \e[31mFAIL\e[0m\r\nPass \u{9B}2J")->forStep('a', "Step\x07", 1)], 100, "Esc\ttab"),
      ], 'SSO'),
    ]);

    $runner = $this->createMock(ScheduledRunnerInterface::class);
    $runner->expects($this->once())->method('run')->willReturn($report);

    $rows = (new IntegrationReportCommands($runner))->run()->getArrayCopy();

    $this->assertSame([
      ['integration' => 'Stripe', 'check' => 'Payments API', 'status' => 'Pass', 'time' => 30, 'message' => ''],
      ['integration' => 'Stripe', 'check' => 'Webhooks', 'status' => 'Slow', 'time' => 150, 'message' => ''],
      ['integration' => 'Stripe', 'check' => 'Checkout', 'status' => 'Not run', 'time' => 0, 'message' => 'Browser checks run only on the report page.'],
      ['integration' => 'SSO', 'check' => 'Login', 'status' => 'Fail', 'time' => 12, 'message' => 'Login form: Timed out.'],
      ['integration' => 'SSO', 'check' => 'Logout', 'status' => 'Fail', 'time' => 3, 'message' => 'Logout: HTTP 500'],
      ['integration' => 'SSO', 'check' => 'Token', 'status' => 'Fail', 'time' => 2, 'message' => 'Token issued'],
      ['integration' => 'SSO', 'check' => 'Esc tab', 'status' => 'Fail', 'time' => 1, 'message' => 'Step : Red  [31mFAIL [0m  Pass  2J'],
    ], $rows);
  }

  /**
   * Test that the console prints the text of a service without styling it.
   *
   * @param string $message
   *   The step message.
   * @param string $expected
   *   The text that the console prints.
   */
  #[DataProvider('dataProviderConsoleTags')]
  public function testConsoleTags(string $message, string $expected): void {
    $report = new Report(1000, [new IntegrationResult('sso', [new CheckResult('login', [StepResult::fail($message)->forStep('a', 'Page', 5)], 100, 'Login')], 'SSO')]);
    $runner = $this->createMock(ScheduledRunnerInterface::class);
    $runner->method('run')->willReturn($report);

    $rows = (new IntegrationReportCommands($runner))->run()->getArrayCopy();

    $this->assertSame($expected, $rows[0]['message']);
    $this->assertSame($expected, (new OutputFormatter(TRUE))->format($rows[0]['message']));
  }

  /**
   * Data provider for testConsoleTags().
   *
   * @return array<string, array{string, string}>
   *   The step message and the printed text.
   */
  public static function dataProviderConsoleTags(): array {
    return [
      'link' => ['<href=https://example.com>Docs</>', 'Page: < href=https://example.com>Docs< />'],
      'style' => ['<ERROR>Down</ERROR>', 'Page: < ERROR>Down< /ERROR>'],
      'unknown color' => ['<fg=nosuch>Down', 'Page: < fg=nosuch>Down'],
      'tag split by a control character' => ["<\x07info>Down", 'Page: < info>Down'],
      'comparison' => ['1 < 2 and 3 <4', 'Page: 1 < 2 and 3 <4'],
    ];
  }

  /**
   * Test that the run command fails while another run holds the lock.
   */
  public function testRunWhileLocked(): void {
    $runner = $this->createMock(ScheduledRunnerInterface::class);
    $runner->method('run')->willThrowException(new RunInProgressException('Another run of the integration checks is in progress.'));

    $this->expectException(RunInProgressException::class);
    (new IntegrationReportCommands($runner))->run();
  }

}
