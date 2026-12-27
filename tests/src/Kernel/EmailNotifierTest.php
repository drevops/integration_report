<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Kernel;

use Drupal\Core\Render\Markup;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\integration_report\Notification\CheckChange;
use Drupal\integration_report\Notification\EmailNotifier;
use Drupal\integration_report\Notification\Notification;
use Drupal\integration_report\Notification\StatusChange;
use Drupal\integration_report\Report\Report;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\StepResult;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the email notifier.
 *
 * @coversDefaultClass \Drupal\integration_report\Notification\EmailNotifier
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class EmailNotifierTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'integration_report'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['system', 'integration_report']);
    $this->config('system.site')->set('name', 'Shop & Co')->set('mail', 'site@example.com')->save();
    $this->config('integration_report.settings')->set('recipients', ['ops@example.com', 'dev@example.com', 'ops@example.com'])->save();
  }

  /**
   * Test that the notifier is a tagged service.
   */
  public function testService(): void {
    $notifier = $this->container->get('integration_report.email_notifier');

    $this->assertSame(EmailNotifier::class, $notifier::class);
  }

  /**
   * Test that each recipient gets 1 email with the changes.
   */
  public function testNotify(): void {
    $stripe = $this->integration('stripe', 'Stripe', [
      $this->failingCheck('api', 'Payments API', 'API answers', 'Could not connect to https://api.example.com.'),
      $this->passingCheck('webhooks', 'Webhooks'),
    ]);

    $this->notifier()->notify(new Notification(new Report(1000, [$stripe]), [
      new CheckChange($stripe, $stripe->checkResults[0], StatusChange::Failed),
      new CheckChange($stripe, $stripe->checkResults[1], StatusChange::Recovered),
    ]));

    $mails = $this->getMails();
    $this->assertSame(['ops@example.com', 'dev@example.com'], array_column($mails, 'to'));

    $mail = $mails[0];
    $this->assertSame('integration_report_notification', $mail['id']);
    $this->assertSame('en', $mail['langcode']);
    $this->assertSame('Shop & Co: integration checks changed status (1 started failing, 1 recovered)', $mail['subject']);

    $body = $this->normalize($mail['body']);
    $this->assertStringContainsString('Scheduled integration checks on Shop & Co changed status.', $body);
    $this->assertMatchesRegularExpression('#Started failing: \* Stripe: Payments API\. Failed step: API answers\. Could not connect to https://api\.example\.com\. Recovered: \* Stripe: Webhooks Integration report: http\S+/admin/reports/integrations$#', $body);
    $this->assertStringNotContainsString('Still failing', $body);
  }

  /**
   * Test the subject for each mix of changes.
   *
   * @param list<\Drupal\integration_report\Notification\StatusChange> $changes
   *   The changes, 1 check each.
   * @param string $expected
   *   The expected subject.
   */
  #[DataProvider('dataProviderSubject')]
  public function testSubject(array $changes, string $expected): void {
    $check_results = [];

    foreach (array_keys($changes) as $delta) {
      $check_results[] = $this->passingCheck('check_' . $delta, 'Check ' . $delta);
    }

    $integration = $this->integration('stripe', 'Stripe', $check_results);
    $check_changes = array_map(static fn(CheckResult $check, StatusChange $change): CheckChange => new CheckChange($integration, $check, $change), $check_results, $changes);

    $this->notifier()->notify(new Notification(new Report(1000, [$integration]), $check_changes));

    $this->assertSame($expected, $this->getMails()[0]['subject']);
  }

  /**
   * Data provider for testSubject().
   *
   * @return array<string, array{list<\Drupal\integration_report\Notification\StatusChange>, string}>
   *   The changes and the expected subject.
   */
  public static function dataProviderSubject(): array {
    return [
      '1 failed' => [[StatusChange::Failed], 'Shop & Co: 1 integration check started failing'],
      '2 failed' => [[StatusChange::Failed, StatusChange::Failed], 'Shop & Co: 2 integration checks started failing'],
      '1 recovered' => [[StatusChange::Recovered], 'Shop & Co: 1 integration check recovered'],
      '3 recovered' => [[StatusChange::Recovered, StatusChange::Recovered, StatusChange::Recovered], 'Shop & Co: 3 integration checks recovered'],
      'both' => [[StatusChange::Recovered, StatusChange::Failed, StatusChange::Failed], 'Shop & Co: integration checks changed status (2 started failing, 1 recovered)'],
    ];
  }

  /**
   * Test that text from a service shows as text and markup loses its tags.
   */
  public function testMessageText(): void {
    $integration = $this->integration('vendor', 'Vendor <b>Pay</b>', [
      $this->failingCheck('api', 'API & SDK', 'Token <check>', '<script>alert(1)</script> Expected 1 < 2 & "ok"'),
      new CheckResult('markup', [StepResult::fail(Markup::create('<em>Denied</em> &amp; logged'))->forStep('auth', 'Auth', 1)], 100, 'Markup check'),
      new CheckResult('empty', [StepResult::fail()->forStep('auth', 'Auth', 1)], 100, 'Empty check'),
    ]);

    $this->notifier()->notify(new Notification(new Report(1000, [$integration]), array_map(static fn(CheckResult $check): CheckChange => new CheckChange($integration, $check, StatusChange::Failed), $integration->checkResults)));

    $body = $this->normalize($this->getMails()[0]['body']);
    $this->assertStringContainsString('Vendor <b>Pay</b>: API & SDK. Failed step: Token <check>. <script>alert(1)</script> Expected 1 < 2 & "ok"', $body);
    $this->assertStringContainsString('Vendor <b>Pay</b>: Markup check. Failed step: Auth. Denied & logged', $body);
    $this->assertStringContainsString('Vendor <b>Pay</b>: Empty check. Failed step: Auth.', $body);
  }

  /**
   * Test that a message stays on the line of its check and has a size limit.
   *
   * @param string $message
   *   The step message.
   * @param string $expected
   *   The expected text of the check in the body.
   */
  #[DataProvider('dataProviderMessageLine')]
  public function testMessageLine(string $message, string $expected): void {
    $integration = $this->integration('vendor', 'Vendor', [$this->failingCheck('api', 'API', 'Token', $message)]);

    $this->notifier()->notify(new Notification(new Report(1000, [$integration]), [new CheckChange($integration, $integration->checkResults[0], StatusChange::Failed)]));

    $params = $this->getMails()[0]['params'];
    $this->assertStringContainsString('<li>Vendor: API. Failed step: Token. ' . $expected . '</li>', (string) $params['body'][1]);
  }

  /**
   * Data provider for testMessageLine().
   *
   * @return array<string, array{string, string}>
   *   The step message and the expected text.
   */
  public static function dataProviderMessageLine(): array {
    return [
      'line breaks' => ["Denied\r\n\r\n* Stripe: Payments API\n", 'Denied * Stripe: Payments API'],
      'Unicode line breaks' => ["Denied\u{85}one\u{2028}two\u{2029}three", 'Denied one two three'],
      'control characters' => ["Denied\x07\e[31m", 'Denied [31m'],
      'invalid UTF-8' => ["Denied \xB1", 'Denied ?'],
      'long' => [str_repeat('a', 5000), str_repeat('a', 999) . '…'],
    ];
  }

  /**
   * Test that the digest lists the failing checks that did not change.
   */
  public function testDigest(): void {
    $stripe = $this->integration('stripe', 'Stripe', [
      $this->failingCheck('api', 'Payments API', 'API answers', 'Timed out.'),
      $this->failingCheck('webhooks', 'Webhooks', 'Endpoint answers', 'HTTP 500.'),
      $this->passingCheck('checkout', 'Checkout'),
    ]);
    $sso = $this->integration('sso', 'SSO', [$this->failingCheck('login', 'Login', 'Login page', '')]);
    $report = new Report(1000, [$stripe, $sso]);

    $this->notifier()->notify(new Notification($report, [new CheckChange($stripe, $stripe->checkResults[1], StatusChange::Failed)], TRUE));

    $body = $this->normalize($this->getMails()[0]['body']);
    $this->assertMatchesRegularExpression('/Started failing: \* Stripe: Webhooks\. Failed step: Endpoint answers\. HTTP 500\. Still failing: \* Stripe: Payments API\. Failed step: API answers\. Timed out\. \* SSO: Login\. Failed step: Login page\. Integration report:/', $body);
    $this->assertStringNotContainsString('Checkout', $body);
  }

  /**
   * Test that nothing is sent without recipients or changes.
   *
   * @param list<string>|null $recipients
   *   The 'recipients' setting, or NULL to remove it.
   * @param bool $with_change
   *   Whether the notification has a change.
   */
  #[DataProvider('dataProviderNothingSent')]
  public function testNothingSent(?array $recipients, bool $with_change): void {
    $settings = $this->config('integration_report.settings');
    ($recipients === NULL ? $settings->clear('recipients') : $settings->set('recipients', $recipients))->save();
    $stripe = $this->integration('stripe', 'Stripe', [$this->failingCheck('api', 'Payments API', 'API answers', 'Timed out.')]);
    $changes = $with_change ? [new CheckChange($stripe, $stripe->checkResults[0], StatusChange::Failed)] : [];

    $this->notifier()->notify(new Notification(new Report(1000, [$stripe]), $changes, TRUE));

    $this->assertSame([], $this->getMails());
  }

  /**
   * Data provider for testNothingSent().
   *
   * @return array<string, array{list<string>|null, bool}>
   *   The 'recipients' setting and whether there is a change.
   */
  public static function dataProviderNothingSent(): array {
    return [
      'no recipients' => [[], TRUE],
      'missing recipients' => [NULL, TRUE],
      'no changes' => [['ops@example.com'], FALSE],
    ];
  }

  /**
   * Returns the email notifier.
   */
  protected function notifier(): EmailNotifier {
    return $this->container->get('integration_report.email_notifier');
  }

  /**
   * Creates an integration result.
   *
   * @param string $id
   *   The integration plugin ID.
   * @param string $label
   *   The label.
   * @param list<\Drupal\integration_report\Result\CheckResult> $checks
   *   The check results.
   */
  protected function integration(string $id, string $label, array $checks): IntegrationResult {
    return new IntegrationResult($id, $checks, $label);
  }

  /**
   * Creates the result of a check whose only step passed.
   */
  protected function passingCheck(string $id, string $label): CheckResult {
    return new CheckResult($id, [StepResult::pass()->forStep('step', 'Step', 1)], 100, $label);
  }

  /**
   * Creates the result of a check whose only step failed.
   */
  protected function failingCheck(string $id, string $label, string $step_label, string $message): CheckResult {
    return new CheckResult($id, [StepResult::fail($message)->forStep('step', $step_label, 1)], 100, $label);
  }

  /**
   * Joins the lines of a mail body with single spaces.
   */
  protected function normalize(string $body): string {
    return trim((string) preg_replace('/\s+/', ' ', $body));
  }

}
