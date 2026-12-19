<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the check frames of the example integrations.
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
   * The check keys of the example integrations, with their frame path.
   */
  protected const CHECKS = [
    'integration_report_example_site/home_page' => 'integration_report_example_site/home_page',
    'integration_report_example_site/content_type' => 'integration_report_example_site/content_type',
    'integration_report_example_browser/echo' => 'integration_report_example_browser/echo/browser',
  ];

  /**
   * Tests that each check frame posts its result to its row.
   */
  public function testCheckFrames(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');
    $this->createAutoScreenshot();

    $page = $this->getSession()->getPage();
    $this->assertNotNull($page->find('css', '.integration-report'), 'Integration report is present.');
    $this->assertCount(2, $page->findAll('css', 'section.integration-report-integration'));

    foreach (static::CHECKS as $key => $frame_path) {
      $row = $page->find('css', '[data-status-result="' . $key . '"]');
      $this->assertNotNull($row, sprintf('Row for %s exists.', $key));
      // A postMessage can resolve a row before this check runs.
      $this->assertTrue($row->hasClass('warning') || $row->hasClass('ok') || $row->hasClass('error'), sprintf('Row for %s has a status class.', $key));
      $this->assertNotNull($page->find('css', '[data-debug-result="' . $key . '"] iframe[src$="/admin/reports/integrations/' . $frame_path . '"]'), sprintf('Frame for %s exists.', $key));
    }

    // Rows get 'status-report-complete' when their postMessage arrives.
    $this->assertJsCondition('document.querySelectorAll(".status-report-complete").length >= 3', 15000);
    $this->createAutoScreenshot();

    foreach (array_keys(static::CHECKS) as $key) {
      $row = $page->find('css', '[data-status-result="' . $key . '"]');
      $this->assertTrue($row->hasClass('ok') || $row->hasClass('error') || $row->hasClass('warning'), sprintf('Row for %s resolved.', $key));
      $this->assertStringContainsString('ms)', $this->elementText('[data-status-result="' . $key . '"] .status-report-response'), sprintf('Row for %s shows the time.', $key));
      $this->assertSame('none', $this->getSession()->evaluateScript('getComputedStyle(document.querySelector(' . json_encode('[data-status-result="' . $key . '"] .ajax-progress') . ')).display'), sprintf('Row for %s hides its throbber.', $key));
      $this->assertGreaterThanOrEqual(1, count($row->findAll('css', 'li.integration-report-step')), sprintf('Row for %s lists its steps.', $key));
    }

    $toggle = $page->find('css', '[data-status-result="' . array_key_first(static::CHECKS) . '"] .integration-report-toggle');
    $this->assertNotNull($toggle);

    // A JavaScript click avoids WebDriver compatibility issues.
    $selector = json_encode('[data-status-result="' . array_key_first(static::CHECKS) . '"] .integration-report-toggle');
    $was_expanded = $toggle->getAttribute('aria-expanded');
    $this->getSession()->executeScript('document.querySelector(' . $selector . ').click()');
    $this->assertNotSame($was_expanded, $toggle->getAttribute('aria-expanded'), 'A click toggles the row.');
    $this->getSession()->executeScript('document.querySelector(' . $selector . ').click()');
    $this->assertSame($was_expanded, $toggle->getAttribute('aria-expanded'), 'A second click toggles it back.');
  }

}
