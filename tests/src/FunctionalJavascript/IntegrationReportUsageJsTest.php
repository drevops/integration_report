<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the report page with the report settings and results it supports.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportUsageJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Tests a successful callback.
   */
  public function testCallbackSuccess(): void {
    $this->visitReportPage(['success' => TRUE, 'messages' => ['Endpoint answered.']]);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'));
    $this->assertFalse($row->hasClass('open'));
    $this->assertStringStartsWith('OK (', $row->find('css', '.status-report-response')->getText());
    $this->assertStringContainsString('Endpoint answered.', (string) $this->getSession()->evaluateScript('document.querySelector(' . json_encode(static::PAYLOAD_ROW . ' .status-report-message') . ').textContent'));
  }

  /**
   * Tests a failed callback.
   */
  public function testCallbackFailure(): void {
    $this->visitReportPage(['success' => FALSE, 'messages' => ['Endpoint refused.']]);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));
    $this->assertTrue($row->hasClass('open'));
    $this->assertStringStartsWith('FAIL (', $row->find('css', '.status-report-response')->getText());
    $this->assertStringContainsString('Endpoint refused.', $row->find('css', '.status-report-message')->getText());
  }

  /**
   * Tests that an exception in the callback shows as a failure.
   *
   * The exception text stays out of the page and goes to the site log.
   */
  public function testCallbackException(): void {
    $this->visitReportPage(['exception' => 'Secret token abc123 rejected.']);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('error'));
    $this->assertStringStartsWith('FAIL (', $row->find('css', '.status-report-response')->getText());

    $message = $row->find('css', '.status-report-message')->getText();
    $this->assertStringContainsString('The check threw an exception.', $message);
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
   * Tests that a report library loads and runs on the report page.
   */
  public function testLibraryLoadsScript(): void {
    $this->visitReportPage(['library' => 'marker']);

    $this->assertJsCondition('window.integrationReportTestJsRan === true', 5000);
    $this->assertSame(1, $this->countElements('script[src*="integration_report_test/js/marker.js"]'));
  }

  /**
   * Tests reports without a callback and without access.
   */
  public function testReportWithoutCallbackOrAccess(): void {
    $this->visitReportPage(['access' => FALSE]);

    $this->assertSame(0, $this->countElements(static::PAYLOAD_ROW), 'Report without access has no row.');
    $this->assertSame(0, $this->countElements('iframe[src$="integration_report_test_payload"]'));

    $row = $this->getSession()->getPage()->find('css', static::BYSTANDER_ROW);
    $this->assertNotNull($row, 'Report without a callback has a row.');
    $this->assertSame(0, $this->countElements('iframe[src$="integration_report_test_bystander"]'), 'Report without a callback has no iframe.');
    $this->assertTrue($row->hasClass('warning'));
    $this->assertSame('Loading...', $row->find('css', '.status-report-response')->getText());
  }

}
