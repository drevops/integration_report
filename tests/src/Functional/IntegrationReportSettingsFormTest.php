<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form of scheduled runs and notifications.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportSettingsFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_test'];

  /**
   * The path of the settings form.
   */
  protected const PATH = '/admin/config/system/integration-report';

  /**
   * The name of the checkbox of the payload integration as a whole.
   */
  protected const PAYLOAD_ALL = 'include[integration_report_test_payload][integration_report_test_payload]';

  /**
   * The name of the checkbox of the payload check.
   */
  protected const PAYLOAD_CHECK = 'include[integration_report_test_payload][integration_report_test_payload/payload]';

  /**
   * The name of the checkbox of the bystander check.
   */
  protected const BYSTANDER_CHECK = 'include[integration_report_test_bystander][integration_report_test_bystander/bystander]';

  /**
   * Test that the form requires its own permission.
   */
  public function testAccess(): void {
    $this->drupalGet(static::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->logIn(['administer integration report', 'access administration pages']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system');
    $this->assertSession()->linkByHrefExists(static::PATH);
  }

  /**
   * Test that the form shows the saved settings.
   */
  public function testDefaults(): void {
    $this->config('integration_report.settings')
      ->set('interval', 7200)
      ->set('include', ['integration_report_test_payload/payload', 'integration_report_test_bystander'])
      ->set('step_timeout', 25)
      ->set('recipients', ['ops@example.com', 'dev@example.com'])
      ->set('digest', TRUE)
      ->save();

    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);

    $this->assertSession()->fieldValueEquals('interval', '7200');
    $this->assertSession()->optionExists('interval', '3600');
    $this->assertSession()->fieldValueEquals('include_mode', 'selected');
    $this->assertSession()->checkboxChecked(static::PAYLOAD_CHECK);
    $this->assertSession()->checkboxNotChecked(static::PAYLOAD_ALL);
    $this->assertSession()->checkboxChecked('include[integration_report_test_bystander][integration_report_test_bystander]');
    $this->assertSession()->fieldValueEquals('step_timeout', '25');
    $this->assertSession()->fieldValueEquals('recipients', "ops@example.com\ndev@example.com");
    $this->assertSession()->checkboxChecked('digest');
  }

  /**
   * Test the checkboxes that the form offers for each integration.
   */
  public function testIncludeOptions(): void {
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js', 'access' => FALSE]);

    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);

    $this->assertSession()->fieldValueEquals('include_mode', 'all');
    $this->assertSession()->fieldExists(static::PAYLOAD_ALL);
    $this->assertSession()->fieldExists(static::PAYLOAD_CHECK);
    $this->assertSession()->fieldNotExists('include[integration_report_test_payload][integration_report_test_payload/browser]');
    $this->assertSession()->fieldExists('include[integration_report_test_catch_all][integration_report_test_catch_all]');
    $this->assertSession()->fieldNotExists('include[integration_report_test_catch_all][integration_report_test_catch_all/catch_all]');
    $this->assertSession()->elementTextEquals('css', 'label[for="edit-include-integration-report-test-payload-integration-report-test-payloadpayload"]', 'Payload check');
  }

  /**
   * Test that the form leaves out a page-only check and marks a schedule-only.
   */
  public function testIncludeOptionsRunOn(): void {
    $this->logIn(['administer integration report']);

    \Drupal::state()->set('integration_report_test.payload', ['run_on' => 'page']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->fieldExists(static::PAYLOAD_ALL);
    $this->assertSession()->fieldNotExists(static::PAYLOAD_CHECK);

    \Drupal::state()->set('integration_report_test.payload', ['run_on' => 'schedule']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->fieldExists(static::PAYLOAD_CHECK);
    $this->assertSession()->elementTextEquals('css', 'label[for="edit-include-integration-report-test-payload-integration-report-test-payloadpayload"]', 'Payload check (schedule only)');
  }

  /**
   * Test that the form saves the settings.
   *
   * @param array<string, string|bool> $edit
   *   The form values.
   * @param array<string, mixed> $expected
   *   The expected settings.
   */
  #[DataProvider('dataProviderSave')]
  public function testSave(array $edit, array $expected): void {
    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);
    $this->submitForm($edit, 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('integration_report.settings');

    foreach ($expected as $key => $value) {
      $this->assertSame($value, $config->get($key), $key);
    }
  }

  /**
   * Data provider for testSave().
   *
   * @return array<string, array{array<string, string|bool>, array<string, mixed>}>
   *   The form values and the expected settings.
   */
  public static function dataProviderSave(): array {
    return [
      'all checks' => [
        ['interval' => '3600', 'include_mode' => 'all', 'step_timeout' => '30', 'recipients' => "ops@example.com\r\n\r\n dev@example.com , ops@example.com", 'digest' => TRUE],
        ['interval' => 3600, 'include' => [], 'step_timeout' => 30, 'recipients' => ['ops@example.com', 'dev@example.com'], 'digest' => TRUE],
      ],
      'selected checks' => [
        ['interval' => '0', 'include_mode' => 'selected', static::PAYLOAD_CHECK => TRUE, static::BYSTANDER_CHECK => TRUE, 'recipients' => '', 'digest' => FALSE],
        ['interval' => 0, 'include' => ['integration_report_test_bystander/bystander', 'integration_report_test_payload/payload'], 'recipients' => [], 'digest' => FALSE],
      ],
      'integration replaces its checks' => [
        ['include_mode' => 'selected', static::PAYLOAD_ALL => TRUE, static::PAYLOAD_CHECK => TRUE],
        ['include' => ['integration_report_test_payload']],
      ],
      'checked boxes with all checks' => [
        ['include_mode' => 'all', static::PAYLOAD_CHECK => TRUE],
        ['include' => []],
      ],
    ];
  }

  /**
   * Test that the form keeps a custom interval and unknown include entries.
   */
  public function testKeepsValuesItCannotShow(): void {
    $this->config('integration_report.settings')
      ->set('interval', 5400)
      ->set('include', ['gone_integration', 'gone_integration/api', 'integration_report_test_bystander'])
      ->save();

    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->optionExists('interval', '5400');
    $this->submitForm([static::PAYLOAD_CHECK => TRUE], 'Save configuration');

    $config = $this->config('integration_report.settings');
    $this->assertSame(5400, $config->get('interval'));
    $this->assertSame(['integration_report_test_bystander', 'integration_report_test_payload/payload', 'gone_integration', 'gone_integration/api'], $config->get('include'));
  }

  /**
   * Test that the form saves when only unknown include entries are selected.
   */
  public function testSavesWithOnlyUnknownEntries(): void {
    $this->config('integration_report.settings')->set('include', ['gone_integration/api'])->save();

    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->fieldValueEquals('include_mode', 'selected');
    $this->submitForm(['recipients' => 'ops@example.com'], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $config = $this->config('integration_report.settings');
    $this->assertSame(['gone_integration/api'], $config->get('include'));
    $this->assertSame(['ops@example.com'], $config->get('recipients'));
  }

  /**
   * Test the validation of the form.
   *
   * @param array<string, string|bool> $edit
   *   The form values.
   * @param string $error
   *   The expected error.
   */
  #[DataProvider('dataProviderValidation')]
  public function testValidation(array $edit, string $error): void {
    $this->logIn(['administer integration report']);
    $this->drupalGet(static::PATH);
    $this->submitForm($edit, 'Save configuration');

    $this->assertSession()->pageTextContains($error);
    $this->assertSession()->pageTextNotContains('The configuration options have been saved.');
    $this->assertSame([], $this->config('integration_report.settings')->get('recipients'));
  }

  /**
   * Data provider for testValidation().
   *
   * @return array<string, array{array<string, string|bool>, string}>
   *   The form values and the expected error.
   */
  public static function dataProviderValidation(): array {
    return [
      'invalid recipient' => [['recipients' => "ops@example.com\nnot-an-address\n<b>x</b>"], 'These are not valid email addresses: not-an-address, <b>x</b>.'],
      'nothing selected' => [['include_mode' => 'selected', 'recipients' => 'ops@example.com'], 'Select at least 1 integration or check, or run all checks.'],
      'step time limit below 1' => [['step_timeout' => '0', 'recipients' => 'ops@example.com'], 'Step time limit must be higher than or equal to 1.'],
    ];
  }

  /**
   * Logs in a new user with the given permissions.
   *
   * @param list<string> $permissions
   *   The permissions.
   */
  protected function logIn(array $permissions): void {
    $account = $this->drupalCreateUser($permissions);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);
  }

}
