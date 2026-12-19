<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use Behat\Mink\Element\NodeElement;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Schedule\ScheduledRunner;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the scheduled runs page.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class ScheduledRunsTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'integration_report', 'integration_report_example', 'integration_report_test'];

  /**
   * The path of the page.
   */
  const string PATH = '/admin/reports/integrations/scheduled-runs';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalPlaceBlock('local_tasks_block');
    $this->drupalPlaceBlock('local_actions_block');
  }

  /**
   * Test that the page needs the report permission and links to the settings.
   */
  public function testAccess(): void {
    $this->drupalGet(static::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->titleEquals('Scheduled runs | Drupal');
    $this->assertSession()->linkNotExists('Scheduled run settings');

    $this->logIn(['access integration report', 'administer integration report']);
    $this->drupalGet(static::PATH);
    $this->assertSession()->linkByHrefExists('/admin/config/system/integration-report');
  }

  /**
   * Test the tabs between the report page and the scheduled runs page.
   */
  public function testTabs(): void {
    $this->logIn(['access integration report']);

    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->linkByHrefExists(static::PATH);
    $this->clickLink('Scheduled runs');
    $this->assertSession()->addressEquals(static::PATH);

    $this->clickLink('Checks');
    $this->assertSession()->addressEquals('/admin/reports/integrations');
  }

  /**
   * Test the summary while scheduled runs are off and nothing has run.
   */
  public function testSummaryOff(): void {
    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);

    $this->assertSummary(['Scheduled runs are off.', 'Last run: never.']);
  }

  /**
   * Test the summary before and after the next run is due.
   */
  public function testSummaryOn(): void {
    $request_time = \Drupal::time()->getRequestTime();
    $this->config('integration_report.settings')->set('interval', 3600)->save();
    $this->logIn(['access integration report']);

    $this->drupalGet(static::PATH);
    $this->assertSummary(['Scheduled runs: every 1 hour.', 'Last run: never.', 'Next run: due now, on the next cron run.']);

    \Drupal::state()->set(ScheduledRunner::LAST_RUN_KEY, $request_time - 600);
    $this->drupalGet(static::PATH);
    $items = $this->summaryItems();
    $this->assertCount(3, $items);
    $this->assertMatchesRegularExpression('/^Last run: .+ \(10 minutes ago\)\.$/', $items[1]);
    $this->assertMatchesRegularExpression('/^Next run: on the first cron run after .+ \(in (49|50) minutes\)\.$/', $items[2]);

    \Drupal::state()->set(ScheduledRunner::LAST_RUN_KEY, $request_time - 7200);
    $this->drupalGet(static::PATH);
    $this->assertSame('Next run: due now, on the next cron run.', $this->summaryItems()[2]);
  }

  /**
   * Test that the summary says when a run holds the lock.
   */
  public function testSummaryRunInProgress(): void {
    $this->assertTrue(\Drupal::lock()->acquire(ScheduledRunner::LOCK_NAME));
    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);

    $this->assertSummary(['Scheduled runs are off.', 'Last run: never.', 'A run is in progress.']);
  }

  /**
   * Test the row of each check: its schedule and its last result.
   */
  public function testRows(): void {
    $time = \Drupal::time()->getRequestTime() - 900;
    $store = \Drupal::service(ResultStoreInterface::class);
    $store->set('integration_report_test_bystander', 'bystander', new StoredResult(ResultStatus::Fail, $time, 12, 'Always fails', 'The service said <b>no</b>.'));
    $store->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Slow, $time, 15000));
    $store->set('integration_report_example_site', 'home_page', new StoredResult(ResultStatus::Fail, $time, 3, 'Home page answers & redirects'));
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js']);
    $this->config('integration_report.settings')->set('include', ['integration_report_test_bystander', 'integration_report_test_payload', 'integration_report_example_site/home_page'])->save();

    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);

    $this->assertSession()->elementsCount('css', 'table.integration-report-schedule tbody tr', 6);
    $this->assertRow('Bystander check', ['Bystander test integration', 'Bystander check', 'Yes', 'FAIL (12ms)', '(15 minutes ago)', 'Always fails: The service said <b>no</b>.'], 'fail');
    $this->assertRow('Payload check', ['Payload test integration', 'Payload check', 'Yes', 'SLOW (15000ms)', '(15 minutes ago)', ''], 'slow');
    $this->assertRow('Browser check', ['Payload test integration', 'Browser check', 'No, a browser check needs a browser', 'Not run yet', '', '']);
    $this->assertRow('Home page', ['Example site', 'Home page', 'Yes', 'FAIL (3ms)', '(15 minutes ago)', 'Home page answers & redirects failed.'], 'fail');
    $this->assertRow('Content type', ['Example site', 'Content type', 'No, not selected in the settings', 'Not run yet', '', '']);
    $this->assertRow('Server call round trip', ['Example browser check', 'Server call round trip', 'No, not selected in the settings', 'Not run yet', '', '']);
    $this->assertSession()->elementNotExists('css', 'table.integration-report-schedule b');
  }

  /**
   * Test that a page-only check hides a stored result from an earlier run.
   */
  public function testPageOnly(): void {
    \Drupal::state()->set('integration_report_test.payload', ['run_on' => 'page']);
    \Drupal::service(ResultStoreInterface::class)->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Fail, \Drupal::time()->getRequestTime(), 12, 'Result'));

    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);

    $this->assertRow('Payload check', ['Payload test integration', 'Payload check', 'No, runs only on the report page', 'Not run yet', '', '']);
  }

  /**
   * Test that the page leaves out integrations and checks without access.
   */
  public function testAccessOfIntegrationsAndChecks(): void {
    $this->logIn(['access integration report']);

    \Drupal::state()->set('integration_report_test.payload', ['check_access' => FALSE]);
    $this->drupalGet(static::PATH);
    $this->assertSession()->pageTextContains('Bystander check');
    $this->assertSession()->pageTextNotContains('Payload check');

    \Drupal::state()->set('integration_report_test.payload', ['access' => FALSE]);
    $this->drupalGet(static::PATH);
    $this->assertSession()->pageTextNotContains('Payload test integration');
  }

  /**
   * Test the row of an integration whose checks can't be loaded.
   */
  public function testBrokenIntegration(): void {
    \Drupal::state()->set('integration_report_test.payload', ['run_on' => 'invalid']);

    $this->logIn(['access integration report']);
    $this->drupalGet(static::PATH);

    $row = $this->assertSession()->elementExists('xpath', '//table[contains(@class, "integration-report-schedule")]//tr[td[1][normalize-space()="Payload test integration"]]');
    $status = $row->find('css', '.integration-report-schedule__status--fail');
    $this->assertNotNull($status);
    $this->assertSame('The checks of this integration could not be loaded. The site log has the details.', trim($status->getText()));
    $this->assertSession()->pageTextContains('Bystander check');
  }

  /**
   * Asserts the lines of the summary.
   *
   * @param list<string> $expected
   *   The expected lines.
   */
  protected function assertSummary(array $expected): void {
    $this->assertSame($expected, $this->summaryItems());
  }

  /**
   * Returns the lines of the summary.
   *
   * @return list<string>
   *   The text of each line.
   */
  protected function summaryItems(): array {
    $items = $this->getSession()->getPage()->findAll('css', '.integration-report-schedule-summary li');

    return array_values(array_map(static fn(NodeElement $item): string => trim($item->getText()), $items));
  }

  /**
   * Asserts the cells and the result colors of the row of a check.
   *
   * @param string $check_label
   *   The label of the check.
   * @param list<string> $expected
   *   The expected text of each cell. The 'Last run' cell is matched by its
   *   end.
   * @param string|null $status
   *   The status value whose colors the 'Last result' cell has, or NULL for a
   *   row without a result.
   */
  protected function assertRow(string $check_label, array $expected, ?string $status = NULL): void {
    $row = $this->assertSession()->elementExists('xpath', '//table[contains(@class, "integration-report-schedule")]//tr[td[2][normalize-space()="' . $check_label . '"]]');
    $cells = array_map(static fn(NodeElement $cell): string => trim($cell->getText()), $row->findAll('css', 'td'));

    $this->assertCount(6, $cells);
    $last_run = $expected[4];

    // The 'Last run' cell starts with a date in the site's format.
    if ($last_run !== '') {
      $this->assertStringEndsWith($last_run, $cells[4]);
      $expected[4] = $cells[4];
    }

    $this->assertSame($expected, $cells);

    $badges = $row->findAll('css', '.integration-report-schedule__status');
    $this->assertCount($status === NULL ? 0 : 1, $badges);

    if ($status !== NULL) {
      $this->assertTrue($badges[0]->hasClass('integration-report-schedule__status--' . $status));
    }
  }

  /**
   * Logs in a user with the given permissions.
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
