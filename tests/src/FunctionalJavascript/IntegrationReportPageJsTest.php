<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the grouped report page: roll-up, steps, toggles and reruns.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportPageJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Selector of the group of the payload integration.
   */
  protected const PAYLOAD_GROUP = '[data-integration="integration_report_test_payload"]';

  /**
   * Selector of the group of the bystander integration.
   */
  protected const BYSTANDER_GROUP = '[data-integration="integration_report_test_bystander"]';

  /**
   * Selector of the row of the payload integration's browser check.
   */
  protected const BROWSER_ROW = '[data-status-result="integration_report_test_payload/browser"]';

  /**
   * Selector of the toggle of the payload group.
   */
  protected const PAYLOAD_GROUP_TOGGLE = self::PAYLOAD_GROUP . ' .integration-report-integration__header .integration-report-toggle';

  /**
   * Selector of the toggle of the payload check.
   */
  protected const PAYLOAD_ROW_TOGGLE = self::PAYLOAD_ROW . ' .integration-report-check__header .integration-report-toggle';

  /**
   * Tests that each integration shows the worst status of its checks.
   */
  public function testStatusRollsUp(): void {
    $this->visitReportPage(['success' => TRUE]);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');
    $this->waitForGroupStatus(static::BYSTANDER_GROUP, 'FAIL');
    $this->createAutoScreenshot();

    $page = $this->getSession()->getPage();
    $this->assertTrue($page->find('css', static::PAYLOAD_GROUP)->hasClass('ok'));
    $this->assertSame('false', $this->toggleState(static::PAYLOAD_GROUP), 'A passing integration stays collapsed.');

    $this->assertTrue($page->find('css', static::BYSTANDER_GROUP)->hasClass('error'));
    $this->assertSame('true', $this->toggleState(static::BYSTANDER_GROUP), 'A failing integration expands.');
    $this->assertSame('true', $this->toggleState(static::BYSTANDER_ROW), 'A failing check expands.');
    $this->assertTrue($page->find('css', static::BYSTANDER_ROW . ' .integration-report-steps')->isVisible());
  }

  /**
   * Tests that a check expands to its steps with status, time and message.
   */
  public function testCheckShowsSteps(): void {
    $this->visitReportPage(['success' => FALSE, 'messages' => ['Endpoint answered.'], 'after_result' => 'Never shown.']);
    $this->waitForPayloadResult();

    $page = $this->getSession()->getPage();
    $steps = $page->find('css', static::PAYLOAD_ROW . ' .integration-report-steps');
    $this->assertNotNull($steps);
    $this->assertTrue($steps->isVisible(), 'A failed check shows its steps.');

    $items = $steps->findAll('css', 'li.integration-report-step');
    $this->assertCount(3, $items);

    $expected = [
      ['pass', 'Passed', 'Message 0', 'Endpoint answered.'],
      ['fail', 'Failed', 'Result', 'The payload failed the check.'],
      ['skipped', 'Skipped', 'After the result', 'Skipped because an earlier step failed.'],
    ];

    foreach ($expected as $delta => [$status, $status_label, $label, $message]) {
      $item = $items[$delta];
      $this->assertTrue($item->hasClass('integration-report-step-' . $status));
      $this->assertSame($status_label, $item->find('css', '.integration-report-step-status')->getText());
      $this->assertSame($label, $item->find('css', '.integration-report-step-label')->getText());
      $this->assertMatchesRegularExpression('/^\(\d+ ms\)$/', $item->find('css', '.integration-report-step-time')->getText());
      $this->assertSame($message, $item->find('css', '.integration-report-step-message')->getText());
    }
  }

  /**
   * Tests that the toggles work with the keyboard and expose their state.
   */
  public function testKeyboardToggles(): void {
    $this->visitReportPage(['success' => TRUE]);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');

    $page = $this->getSession()->getPage();
    $region = $page->find('css', static::PAYLOAD_GROUP . ' .integration-report-integration__region');
    $this->assertNotNull($region);
    $this->assertFalse($region->isVisible());

    $this->pressKey(static::PAYLOAD_GROUP_TOGGLE, "\u{E007}");
    $this->assertSame('true', $this->toggleState(static::PAYLOAD_GROUP), 'Enter expands the integration.');
    $this->assertTrue($region->isVisible());

    $this->pressKey(static::PAYLOAD_ROW_TOGGLE, ' ');
    $this->assertSame('true', $this->toggleState(static::PAYLOAD_ROW), 'Space expands the check.');
    $this->assertTrue($page->find('css', static::PAYLOAD_ROW . ' .integration-report-steps')->isVisible());
    $this->createAutoScreenshot();

    $this->pressKey(static::PAYLOAD_ROW_TOGGLE, "\u{E007}");
    $this->assertSame('false', $this->toggleState(static::PAYLOAD_ROW), 'Enter collapses the check.');

    $this->pressKey(static::PAYLOAD_GROUP_TOGGLE, ' ');
    $this->assertSame('false', $this->toggleState(static::PAYLOAD_GROUP), 'Space collapses the integration.');
    $this->assertFalse($region->isVisible());
  }

  /**
   * Tests that a check runs again without reloading the page.
   */
  public function testRerunCheck(): void {
    $this->visitReportPage(['success' => TRUE]);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');
    $this->getSession()->executeScript('window.integrationReportTestPage = true');

    \Drupal::state()->set('integration_report_test.payload', ['success' => FALSE]);
    $this->jsClick(static::PAYLOAD_ROW . ' [data-rerun-check]');

    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'FAIL');
    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));
    $this->assertStringStartsWith('FAIL (', $this->elementText(static::PAYLOAD_ROW . ' .status-report-response'));
    $this->assertSame(1, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step'), 'The new steps replace the old ones.');
    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestPage === true'), 'The page did not reload.');
  }

  /**
   * Tests that all checks of an integration run again, browser checks too.
   */
  public function testRerunIntegration(): void {
    $this->visitReportPage(['success' => TRUE, 'browser' => 'marker.js']);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');

    // Count the browser check results that arrive after the click.
    $this->getSession()->executeScript(<<<JS
      window.integrationReportTestPage = true;
      window.integrationReportTestBrowserResults = 0;
      const browserDone = Drupal.IntegrationReport.browserDone;
      Drupal.IntegrationReport.browserDone = function (key, settings) {
        window.integrationReportTestBrowserResults += 1;
        return browserDone.call(this, key, settings);
      };
    JS);

    \Drupal::state()->set('integration_report_test.payload', ['success' => FALSE, 'browser' => 'marker.js']);
    $this->jsClick(static::PAYLOAD_GROUP . ' [data-rerun-integration]');

    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'FAIL');
    $this->assertJsCondition('window.integrationReportTestBrowserResults === 1 && document.querySelector(' . json_encode(static::BROWSER_ROW) . ').classList.contains("status-report-complete")', 15000);

    $browser_row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($browser_row);
    $this->assertTrue($browser_row->hasClass('ok'));
    $this->assertSame(1, $this->countElements(static::BROWSER_ROW . ' li.integration-report-step'), 'The browser check reports its step once.');
    $this->assertTrue($this->getSession()->getPage()->find('css', static::PAYLOAD_ROW)->hasClass('error'));
    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestPage === true'), 'The page did not reload.');
  }

  /**
   * Tests that a check shows the result of its last scheduled run.
   */
  public function testLastScheduledRun(): void {
    \Drupal::service(ResultStoreInterface::class)->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Pass, \Drupal::time()->getRequestTime() - 7200, 40));

    $this->visitReportPage(['success' => TRUE]);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');
    $this->jsClick(static::PAYLOAD_GROUP_TOGGLE);
    $this->jsClick(static::PAYLOAD_ROW_TOGGLE);

    $line = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW . ' .integration-report-last-run');
    $this->assertNotNull($line);
    $this->assertTrue($line->isVisible());
    $this->assertSame('Last scheduled run: OK, 2 hours ago.', $line->getText());
    $this->assertSame(0, $this->countElements(static::BYSTANDER_ROW . ' .integration-report-last-run'));
  }

  /**
   * Tests that a schedule-only check shows its stored result until rerun.
   */
  public function testScheduleOnlyCheck(): void {
    \Drupal::service(ResultStoreInterface::class)->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Pass, \Drupal::time()->getRequestTime() - 7200, 40));

    // The check would fail if the page ran it on load.
    $this->visitReportPage(['run_on' => 'schedule', 'success' => FALSE]);
    $this->waitForGroupStatus(static::BYSTANDER_GROUP, 'FAIL');
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');
    $this->createAutoScreenshot();

    $page = $this->getSession()->getPage();
    $this->assertTrue($page->find('css', static::PAYLOAD_GROUP)->hasClass('ok'));
    $this->assertSame('OK (40ms)', $this->elementText(static::PAYLOAD_ROW . ' .status-report-response'));
    $this->assertSame(0, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step'), 'The check did not run on load.');
    $this->assertFalse((bool) $this->getSession()->evaluateScript('document.querySelector(' . json_encode(static::PAYLOAD_ROW . ' iframe') . ').hasAttribute("src")'));

    $this->jsClick(static::PAYLOAD_ROW . ' [data-rerun-check]');
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'FAIL');
    $this->assertStringStartsWith('FAIL (', $this->elementText(static::PAYLOAD_ROW . ' .status-report-response'));
    $this->assertSame(1, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step'), 'Run again ran the check.');
  }

  /**
   * Tests a schedule-only check without a stored result.
   */
  public function testScheduleOnlyCheckNotRunYet(): void {
    $this->visitReportPage(['run_on' => 'schedule']);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'Not run yet');

    $group = $this->getSession()->getPage()->find('css', static::PAYLOAD_GROUP);
    $this->assertNotNull($group);
    $this->assertFalse($group->hasClass('ok') || $group->hasClass('warning') || $group->hasClass('error'));
    $this->assertSame('Not run yet', $this->elementText(static::PAYLOAD_ROW . ' .status-report-response'));
    $this->assertFalse((bool) $this->getSession()->evaluateScript('document.querySelector(' . json_encode(static::PAYLOAD_GROUP . ' [data-rerun-integration]') . ').disabled'));

    $this->jsClick(static::PAYLOAD_GROUP . ' [data-rerun-integration]');
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'OK');
  }

  /**
   * Tests that a failed schedule-only check expands like a failed run.
   */
  public function testScheduleOnlyCheckFailed(): void {
    \Drupal::service(ResultStoreInterface::class)->set('integration_report_test_payload', 'payload', new StoredResult(ResultStatus::Fail, \Drupal::time()->getRequestTime() - 60, 12, 'Result', 'The payload failed the check.'));

    $this->visitReportPage(['run_on' => 'schedule']);
    $this->waitForGroupStatus(static::PAYLOAD_GROUP, 'FAIL');

    $this->assertSame('true', $this->toggleState(static::PAYLOAD_GROUP));
    $this->assertSame('true', $this->toggleState(static::PAYLOAD_ROW));
    $this->assertTrue($this->getSession()->getPage()->find('css', static::PAYLOAD_ROW . ' .integration-report-last-run')->isVisible());
  }

  /**
   * Waits for the heading of an integration to show a status.
   *
   * @param string $selector
   *   The selector of the integration.
   * @param string $status
   *   The status text, such as 'OK' or 'FAIL'.
   */
  protected function waitForGroupStatus(string $selector, string $status): void {
    $element = json_encode($selector . ' .integration-report-integration__header .integration-report-status');
    $this->assertJsCondition('document.querySelector(' . $element . ').textContent === ' . json_encode($status), 15000);
  }

  /**
   * Clicks an element with a JavaScript click.
   *
   * @param string $selector
   *   The selector of the element.
   */
  protected function jsClick(string $selector): void {
    $this->getSession()->executeScript('document.querySelector(' . json_encode($selector) . ').click()');
  }

  /**
   * Sends a key to an element through WebDriver, as a user types it.
   *
   * @param string $selector
   *   The selector of the element.
   * @param string $key
   *   The key, such as ' ' or the WebDriver code of Enter.
   */
  protected function pressKey(string $selector, string $key): void {
    $driver = $this->getSession()->getDriver();
    $this->assertTrue(method_exists($driver, 'getWebDriverSession'));

    $driver->getWebDriverSession()->element('css selector', $selector)->postValue(['text' => $key]);
  }

}
