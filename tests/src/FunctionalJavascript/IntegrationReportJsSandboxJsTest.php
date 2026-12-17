<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the 'js' setting script runs confined to its sandboxed frame.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportJsSandboxJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Tests that the script reaches neither the page nor the viewer's session.
   */
  public function testScriptCannotActWithViewerSession(): void {
    $this->visitReportPage(['js' => 'act-as-admin.js'], ['administer users']);

    $this->waitForPayloadMessage('Reached');

    $messages = (string) $this->getSession()->evaluateScript('document.querySelector(' . json_encode(static::PAYLOAD_ROW . ' .status-report-message') . ').textContent');
    $this->assertStringContainsString('Reached nothing', $messages);

    $accounts = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => 'integration_report_attacker']);
    $this->assertCount(0, $accounts, 'The script did not create a user account.');
  }

  /**
   * Tests that the script cannot post a result for another report.
   */
  public function testScriptCannotForgeAnotherReportResult(): void {
    $this->visitReportPage(['js' => 'forge-result.js']);

    // The sandbox channel attributes the message to the script's own report.
    $this->waitForPayloadMessage('Forged by the report script');

    $row = $this->getSession()->getPage()->find('css', static::BYSTANDER_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('warning'));
    $this->assertFalse($row->hasClass('ok'));
    $this->assertSame('Loading...', $row->find('css', '.status-report-response')->getText());
    $this->assertStringNotContainsString('Forged', $row->find('css', '.status-report-message')->getText());
  }

  /**
   * Tests that the script runs in a frame, not on the report page.
   */
  public function testScriptRunsInSandboxedFrame(): void {
    $this->visitReportPage(['js' => 'marker.js']);

    $this->waitForPayloadMessage('Marker script ran.');

    $this->assertSame(0, $this->countElements('script[src*="integration_report_test/js/marker.js"]'));
    $this->assertSame(1, $this->countElements('iframe[sandbox="allow-scripts"][data-report-sandbox="IntegrationReportTestPayload"]'));
    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestJsRan === undefined'), 'The script did not run on the report page.');
  }

  /**
   * Tests that the sandbox page has an opaque origin outside the iframe too.
   */
  public function testSandboxPageHasOpaqueOrigin(): void {
    $this->visitReportPage(['js' => 'marker.js']);

    // drupalGet() and the JavaScript error check after each test read
    // sessionStorage, which the sandboxed page blocks.
    $this->getSession()->visit($this->buildUrl('/admin/reports/integrations/IntegrationReportTestPayload/sandbox'));

    $this->assertTrue($this->getSession()->evaluateScript('window.integrationReportTestJsRan === true'));
    $this->assertSame('null', $this->getSession()->evaluateScript('window.origin'));

    $this->drupalGet('/admin/reports/integrations');
  }

  /**
   * Waits for a text in the messages of the payload report row.
   */
  protected function waitForPayloadMessage(string $text): void {
    $selector = json_encode(static::PAYLOAD_ROW . ' .status-report-message');
    $this->assertJsCondition('document.querySelector(' . $selector . ').textContent.includes(' . json_encode($text) . ')', 10000);
  }

}
