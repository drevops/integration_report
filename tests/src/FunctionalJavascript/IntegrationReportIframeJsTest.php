<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests iframe-based integration report status flow.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportIframeJsTest extends IntegrationReportJsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example'];

  /**
   * Tests that the report page renders with iframes and receives postMessages.
   */
  public function testIframeStatusFlow(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');
    $this->createAutoScreenshot();

    $page = $this->getSession()->getPage();

    $table = $page->find('css', 'table.integration-report-table');
    $this->assertNotNull($table, 'Integration report table is present.');

    $row1 = $page->find('css', '[data-status-result="integration_report_example_1"]');
    $row2 = $page->find('css', '[data-status-result="integration_report_example_2"]');
    $this->assertNotNull($row1, 'Report row for Example 1 exists.');
    $this->assertNotNull($row2, 'Report row for Example 2 exists.');

    // A postMessage can resolve a row before this check runs.
    $this->assertTrue($row1->hasClass('warning') || $row1->hasClass('ok') || $row1->hasClass('error'), 'Row 1 has a status class.');
    $this->assertTrue($row2->hasClass('warning') || $row2->hasClass('ok') || $row2->hasClass('error'), 'Row 2 has a status class.');

    $iframes = $page->findAll('css', '.integration-report-debug-result iframe');
    $this->assertNotEmpty($iframes, 'Iframes are present on the page.');

    $iframe_srcs = [];
    foreach ($iframes as $iframe) {
      $iframe_srcs[] = $iframe->getAttribute('src');
    }
    $this->assertNotEmpty(array_filter($iframe_srcs, fn(?string $src): bool => str_contains((string) $src, '/admin/reports/integrations/integration_report_example_1')));
    $this->assertNotEmpty(array_filter($iframe_srcs, fn(?string $src): bool => str_contains((string) $src, '/admin/reports/integrations/integration_report_example_2')));

    // Rows get 'status-report-complete' when their postMessage arrives.
    $this->assertJsCondition('document.querySelectorAll(".status-report-complete").length >= 2', 15000);
    $this->createAutoScreenshot();

    $row1 = $page->find('css', '[data-status-result="integration_report_example_1"]');
    $row2 = $page->find('css', '[data-status-result="integration_report_example_2"]');
    $this->assertTrue($row1->hasClass('ok') || $row1->hasClass('error'), 'Row 1 resolved to ok or error.');
    $this->assertTrue($row2->hasClass('ok') || $row2->hasClass('error'), 'Row 2 resolved to ok or error.');

    $response1 = $row1->find('css', '.status-report-response')->getText();
    $response2 = $row2->find('css', '.status-report-response')->getText();
    $this->assertStringContainsString('ms)', $response1, 'Row 1 shows response time.');
    $this->assertStringContainsString('ms)', $response2, 'Row 2 shows response time.');

    $this->assertNull($row1->find('css', '.ajax-progress'), 'Row 1 throbber removed.');
    $this->assertNull($row2->find('css', '.ajax-progress'), 'Row 2 throbber removed.');

    $debug1 = $page->find('css', '[data-debug-result="integration_report_example_1"]');
    $debug2 = $page->find('css', '[data-debug-result="integration_report_example_2"]');
    $this->assertNotNull($debug1, 'Debug section for Example 1 exists.');
    $this->assertNotNull($debug2, 'Debug section for Example 2 exists.');

    // A JavaScript click avoids WebDriver compatibility issues with Drupal 10.
    $this->assertFalse($row1->hasClass('open'), 'Row 1 is not open before click.');
    $this->getSession()->executeScript('document.querySelector("[data-status-result=integration_report_example_1]").click()');
    $this->assertTrue($row1->hasClass('open'), 'Row 1 is open after click.');
    $this->getSession()->executeScript('document.querySelector("[data-status-result=integration_report_example_1]").click()');
    $this->assertFalse($row1->hasClass('open'), 'Row 1 is closed after second click.');
  }

}
