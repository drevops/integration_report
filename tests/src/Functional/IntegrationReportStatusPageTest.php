<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\BrowserTestBase;

/**
 * Tests the statusPage() markup on the report page.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportStatusPageTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example', 'integration_report_test'];

  /**
   * Tests that statusPage() markup is filtered and the report scripts kept.
   */
  public function testStatusPageMarkupIsFiltered(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Status page test report');

    $this->assertSession()->responseContains('<div class="status-page-test-safe">Safe <strong>status</strong> markup</div>');
    $this->assertSession()->responseContains('<img src="/status-page-test.png">');
    $this->assertSession()->pageTextContains('Status page test link');
    $this->assertSession()->responseNotContains('<script>window.statusPageXss');
    $this->assertSession()->responseNotContains('onerror=');
    $this->assertSession()->responseNotContains('javascript:window.statusPageXss');

    $this->assertSession()->responseContains('<div class="extra-status-markup">Optional footer markup from the Report example 1</div>');
    $this->assertSession()->responseContains('<div class="extra-status-markup">Optional footer markup from the Report example 2</div>');
    $this->assertSession()->responseContains('integration-report-example.js');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/IntegrationReportExample1"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/IntegrationReportExample2"]');
  }

}
