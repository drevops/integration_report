<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\BrowserTestBase;

/**
 * Test functional integration report.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example'];

  /**
   * Test integration report.
   */
  public function testIntegrationReport(): void {
    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('admin/reports/integrations/integration_report_example_1');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('admin/reports/integrations/integration_report_example_2');
    $this->assertSession()->statusCodeEquals(403);

    $acccount = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($acccount);
    $this->drupalLogin($acccount);

    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Report example 1');
    $this->assertSession()->pageTextContains('Report example 1 description');

    $this->assertSession()->pageTextContains('Report example 2');
    $this->assertSession()->pageTextContains('Report example 2 description - open browser developer tools and assert that the test string was posted');

    $this->assertSession()->elementsCount('css', 'tr[data-status-result]', 2);
    $this->assertSession()->elementAttributeContains('css', 'tr[data-status-result]:first-child', 'data-status-result', 'integration_report_example_1');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_example_1"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_example_2"]');
    $this->assertSession()->elementExists('css', 'script[src*="integration_report_example/js/integration-report-example.js"]');
    $this->assertSession()->pageTextContains('Optional footer markup from the Report example 1');
    $this->assertSession()->pageTextContains('Optional footer markup from the Report example 2');

    $this->drupalGet('admin/reports/integrations/integration_report_example_1');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/reports/integrations/integration_report_example_2');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Test that the JS callback does not reflect an unknown report ID as markup.
   */
  public function testJsCallbackUnknownIdIsEscaped(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/integrations/<img src=x onerror=alert(1)>');
    $this->assertSession()->statusCodeEquals(400);
    $this->assertSession()->responseNotContains('<img src=x onerror=alert(1)>');
    $this->assertSession()->responseContains('&lt;img src=x onerror=alert(1)&gt;');
  }

}
