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
   * Tests that safe markup in messages and statusPage() is kept.
   */
  public function testSafeMarkupIsKept(): void {
    $this->visitReportPage([
      'markup_messages' => ['<strong>Bold</strong> <a href="https://example.com/status">Status</a>'],
      'status_page' => '<div class="status-page-safe">Safe <strong>footer</strong> <a href="https://example.com/footer">Footer link</a></div>',
    ]);
    $this->waitForPayloadResult();

    $messages = static::PAYLOAD_ROW . ' .status-report-message li';
    $this->assertSame(1, $this->countElements($messages . ' strong'));
    $this->assertSame(1, $this->countElements($messages . ' a[href="https://example.com/status"]'));
    $this->assertSame(1, $this->countElements('.status-page-safe strong'));
    $this->assertSame(1, $this->countElements('.status-page-safe a[href="https://example.com/footer"]'));
  }

  /**
   * Tests that the 'js' setting script reports a result for its row.
   */
  public function testJsSettingReportsResult(): void {
    $this->visitReportPage(['js' => 'marker.js', 'success' => TRUE, 'messages' => ['Endpoint answered.']]);

    $selector = json_encode(static::PAYLOAD_ROW . ' .status-report-message');
    $this->assertJsCondition('document.querySelector(' . $selector . ').textContent.includes("Marker script ran.")', 10000);
    $this->waitForPayloadResult();

    $row = $this->getSession()->getPage()->find('css', static::PAYLOAD_ROW);
    $this->assertNotNull($row);
    $this->assertTrue($row->hasClass('ok'));
  }

  /**
   * Tests that the 'libraries' setting attaches libraries to the report page.
   */
  public function testLibrariesSettingAttachesLibrary(): void {
    $this->visitReportPage(['libraries' => ['integration_report_test/page_marker']]);

    $this->assertJsCondition('window.integrationReportTestLibraryRan === true', 5000);
  }

  /**
   * Tests reports without a callback and without access.
   */
  public function testReportWithoutCallbackOrAccess(): void {
    $this->visitReportPage(['access' => FALSE]);

    $this->assertSame(0, $this->countElements(static::PAYLOAD_ROW), 'Report without access has no row.');
    $this->assertSame(0, $this->countElements('iframe[src$="IntegrationReportTestPayload"]'));

    $row = $this->getSession()->getPage()->find('css', static::BYSTANDER_ROW);
    $this->assertNotNull($row, 'Report without a callback has a row.');
    $this->assertSame(0, $this->countElements('iframe[src$="IntegrationReportTestBystander"]'), 'Report without a callback has no iframe.');
    $this->assertTrue($row->hasClass('warning'));
    $this->assertSame('Loading...', $row->find('css', '.status-report-response')->getText());
  }

}
