<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the report page with the integration settings and results it supports.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportUsageJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Tests a check whose steps all pass.
   */
  public function testCheckPasses(): void {
    $this->visitReportPage(['success' => TRUE, 'messages' => ['Endpoint answered.']]);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'));
    $this->assertFalse($row->hasClass('open'));
    $this->assertStringStartsWith('OK (', $row->find('css', '.status-report-response')->getText());
    $this->assertStringContainsString('Endpoint answered.', $this->messageText());
    $this->assertSame(2, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step-pass'));
  }

  /**
   * Tests a check with a failing step, and the step after it skipped.
   */
  public function testCheckFails(): void {
    $this->visitReportPage(['success' => FALSE, 'messages' => ['Endpoint refused.'], 'after_result' => 'Never shown.']);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));
    $this->assertTrue($row->hasClass('open'));
    $this->assertStringStartsWith('FAIL (', $row->find('css', '.status-report-response')->getText());

    $message = $this->messageText();
    $this->assertStringContainsString('Endpoint refused.', $message);
    $this->assertStringContainsString('The payload failed the check.', $message);
    $this->assertStringContainsString('Skipped because an earlier step failed.', $message);
    $this->assertStringNotContainsString('Never shown.', $message);
    $this->assertSame(1, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step-pass'));
    $this->assertSame(1, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step-fail'));
    $this->assertSame(1, $this->countElements(static::PAYLOAD_ROW . ' li.integration-report-step-skipped'));
  }

  /**
   * Tests that an exception in a step shows as a failure.
   *
   * The exception text stays out of the page and goes to the site log.
   */
  public function testStepException(): void {
    $this->visitReportPage(['exception' => 'Secret token abc123 rejected.']);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));
    $this->assertStringStartsWith('FAIL (', $row->find('css', '.status-report-response')->getText());

    $message = $this->messageText();
    $this->assertStringContainsString('The step threw an exception.', $message);
    $this->assertStringNotContainsString('abc123', $message);
  }

  /**
   * Tests that safe markup in messages and build() is kept.
   */
  public function testSafeMarkupIsKept(): void {
    $this->visitReportPage([
      'markup_messages' => ['<strong>Bold</strong> <a href="https://example.com/status">Status</a>'],
      'build_markup' => '<div class="status-page-safe">Safe <strong>footer</strong> <a href="https://example.com/footer">Footer link</a></div>',
    ]);
    $this->waitForPayloadResult();

    $messages = static::PAYLOAD_ROW . ' .status-report-message li';
    $this->assertSame(1, $this->countElements($messages . ' strong'));
    $this->assertSame(1, $this->countElements($messages . ' a[href="https://example.com/status"]'));
    $this->assertSame(1, $this->countElements('.status-page-safe strong'));
    $this->assertSame(1, $this->countElements('.status-page-safe a[href="https://example.com/footer"]'));
  }

  /**
   * Tests that an integration library loads and runs on the report page.
   */
  public function testLibraryLoadsScript(): void {
    $this->visitReportPage(['library' => 'marker']);

    $this->assertJsCondition('window.integrationReportTestJsRan === true', 5000);
    $this->assertSame(1, $this->countElements('script[src*="integration_report_test/js/marker.js"]'));
  }

  /**
   * Tests an integration without access.
   */
  public function testIntegrationWithoutAccess(): void {
    $this->visitReportPage(['access' => FALSE]);

    $this->assertSame(0, $this->countElements('[data-integration="integration_report_test_payload"]'), 'Integration without access has no heading.');
    $this->assertSame(0, $this->countElements(static::PAYLOAD_ROW), 'Integration without access has no check rows.');
    $this->assertSame(0, $this->countElements('iframe[src$="integration_report_test_payload/payload"]'));
    $this->assertSame(1, $this->countElements(static::BYSTANDER_ROW), 'Other integrations stay on the page.');
  }

  /**
   * Tests a check without access.
   */
  public function testCheckWithoutAccess(): void {
    $this->visitReportPage(['check_access' => FALSE]);

    $this->assertSame(1, $this->countElements('[data-integration="integration_report_test_payload"]'), 'The integration keeps its heading.');
    $this->assertSame(0, $this->countElements(static::PAYLOAD_ROW), 'Check without access has no row.');
    $this->assertSame(0, $this->countElements('iframe[src$="integration_report_test_payload/payload"]'));
  }

  /**
   * Returns the text of the messages in the payload check row.
   */
  protected function messageText(): string {
    return (string) $this->getSession()->evaluateScript('document.querySelector(' . json_encode(static::PAYLOAD_ROW . ' .status-report-message') . ').textContent');
  }

}
