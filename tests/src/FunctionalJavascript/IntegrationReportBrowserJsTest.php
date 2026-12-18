<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests browser checks: their isolated frame, steps and server calls.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportBrowserJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Selector of the row of the payload integration's browser check.
   */
  protected const BROWSER_ROW = '[data-status-result="integration_report_test_payload/browser"]';

  /**
   * Tests that the script reaches neither the page nor the viewer's session.
   *
   * Each step of the script passes when the sandbox blocks its attempt.
   */
  public function testScriptCannotActWithViewerSession(): void {
    $this->visitReportPage(['browser' => 'act-as-admin.js'], ['administer users']);
    $this->waitForRow(static::BROWSER_ROW);

    $text = $this->rowMessages(static::BROWSER_ROW);
    $this->assertStringNotContainsString('Reached', $text);
    $this->assertSame(5, $this->countElements(static::BROWSER_ROW . ' li.integration-report-step-pass'), $text);

    $accounts = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => 'integration_report_attacker']);
    $this->assertCount(0, $accounts, 'The script did not create a user account.');
  }

  /**
   * Tests that the script cannot post a result for another check.
   */
  public function testScriptCannotForgeAnotherCheckResult(): void {
    $this->visitReportPage(['browser' => 'forge-result.js']);
    $this->waitForRow(static::BROWSER_ROW);
    $this->waitForRow(static::BYSTANDER_ROW);

    // The page takes the check from the sending frame, so the forged step
    // lands in the script's own row.
    $this->assertStringContainsString('Own step', $this->rowMessages(static::BROWSER_ROW));
    $this->assertStringContainsString('Forged by the report script', $this->rowMessages(static::BROWSER_ROW));

    $bystander = $this->getSession()->getPage()->find('css', static::BYSTANDER_ROW);
    $this->assertNotNull($bystander);
    $this->assertTrue($bystander->hasClass('error'), 'The bystander keeps its own failing result.');
    $this->assertFalse($bystander->hasClass('ok'));
    $this->assertStringNotContainsString('Forged', $this->rowMessages(static::BYSTANDER_ROW));
  }

  /**
   * Tests that the script runs in a sandboxed frame with the data from PHP.
   */
  public function testScriptRunsInSandboxedFrame(): void {
    $this->visitReportPage(['browser' => 'marker.js']);
    $this->waitForRow(static::BROWSER_ROW);

    $row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'), $this->rowMessages(static::BROWSER_ROW));
    $this->assertStringContainsString('Marker script ran', $this->rowMessages(static::BROWSER_ROW));

    $this->assertSame(1, $this->countElements('iframe[sandbox="allow-scripts"][data-browser-check="integration_report_test_payload/browser"]'));
    $this->assertSame(0, $this->countElements('script[src*="integration_report_test/js/marker.js"]'));
    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestJsRan === undefined'), 'The script did not run on the report page.');
  }

  /**
   * Tests a script on the full page of an anonymous visitor.
   */
  public function testAnonymousPage(): void {
    $this->visitReportPage(['browser' => 'marker.js', 'browser_page' => 'anonymous']);
    $this->waitForRow(static::BROWSER_ROW);

    $row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'), $this->rowMessages(static::BROWSER_ROW));
  }

  /**
   * Tests listed, failing and unlisted server calls.
   */
  public function testServerCalls(): void {
    $this->visitReportPage(['browser' => 'server-call.js']);
    $this->waitForRow(static::BROWSER_ROW);

    $text = $this->rowMessages(static::BROWSER_ROW);
    $row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'), $text);
    $this->assertStringContainsString('Echo returns the payload', $text);
    $this->assertStringContainsString('Errors: The server call failed. The site log has the details. | The check has no such server call.', $text);
    $this->assertStringNotContainsString('abc123', $text);
  }

  /**
   * Tests server calls that the integration's catch-all handler takes.
   */
  public function testCatchAllServerCalls(): void {
    \Drupal::state()->set('integration_report_test.catch_all', TRUE);
    $this->visitReportPage([]);

    $selector = '[data-status-result="integration_report_test_catch_all/catch_all"]';
    $this->waitForRow($selector);

    $this->assertStringContainsString('Answer: catch_all/anything | The server call failed. The site log has the details.', $this->rowMessages($selector));
  }

  /**
   * Tests that a failed step skips the steps after it.
   */
  public function testFailedStepSkipsLaterSteps(): void {
    $this->visitReportPage(['browser' => 'fail-then-skip.js']);
    $this->waitForRow(static::BROWSER_ROW);

    $row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));

    $text = $this->rowMessages(static::BROWSER_ROW);
    $this->assertStringContainsString('Vendor SDK did not load.', $text);
    $this->assertSame(1, $this->countElements(static::BROWSER_ROW . ' li.integration-report-step-pass'));
    $this->assertSame(1, $this->countElements(static::BROWSER_ROW . ' li.integration-report-step-fail'));
    $this->assertSame(1, $this->countElements(static::BROWSER_ROW . ' li.integration-report-step-skipped'));
  }

  /**
   * Tests that an error outside a step fails the check with a generic message.
   */
  public function testErrorOutsideStepFailsCheck(): void {
    $this->visitReportPage(['browser' => 'throws.js']);
    $this->waitForRow(static::BROWSER_ROW);

    $row = $this->getSession()->getPage()->find('css', static::BROWSER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));

    $text = $this->rowMessages(static::BROWSER_ROW);
    $this->assertStringContainsString('The script threw an error.', $text);
    $this->assertStringNotContainsString('abc123', $text);
  }

  /**
   * Tests that the browser page has an opaque origin outside the frame too.
   */
  public function testBrowserPageHasOpaqueOrigin(): void {
    $this->visitReportPage(['browser' => 'marker.js']);

    // drupalGet() and the JavaScript error check after each test read
    // sessionStorage, which the sandboxed page blocks.
    $this->getSession()->visit($this->buildUrl('/admin/reports/integrations/integration_report_test_payload/browser/browser'));

    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestJsRan === true'));
    $this->assertSame('null', $this->getSession()->evaluateScript('window.origin'));
    $this->assertSame(0, $this->getSession()->evaluateScript('window.drupalSettings.user.uid'), 'The page renders for an anonymous visitor.');

    $this->drupalGet('/admin/reports/integrations');
  }

  /**
   * Waits for a check row to receive its result.
   *
   * @param string $selector
   *   The selector of the row.
   */
  protected function waitForRow(string $selector): void {
    $this->assertJsCondition('document.querySelector(' . json_encode($selector) . ').classList.contains("status-report-complete")', 15000);
  }

  /**
   * Returns the text of the messages in a check row.
   *
   * @param string $selector
   *   The selector of the row.
   */
  protected function rowMessages(string $selector): string {
    return (string) $this->getSession()->evaluateScript('document.querySelector(' . json_encode($selector . ' .status-report-message') . ').textContent');
  }

}
