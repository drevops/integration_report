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
    $this->drupalGet('admin/reports/integrations/IntegrationReportExample1');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('admin/reports/integrations/IntegrationReportExample2');
    $this->assertSession()->statusCodeEquals(403);

    $acccount = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($acccount);
    $this->drupalLogin($acccount);

    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Report example 1');
    $this->assertSession()->pageTextContains('Report example 1 description');

    $this->assertSession()->pageTextContains('Report example 2');
    $this->assertSession()->pageTextContains('Report example 2 description - its script reports a result from a sandboxed frame');

    $this->drupalGet('admin/reports/integrations/IntegrationReportExample1');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/reports/integrations/IntegrationReportExample2');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Test that the JS callback does not reflect an unknown class name as markup.
   */
  public function testJsCallbackUnknownClassIsEscaped(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/integrations/<img src=x onerror=alert(1)>');
    $this->assertSession()->statusCodeEquals(400);
    $this->assertSession()->responseNotContains('<img src=x onerror=alert(1)>');
    $this->assertSession()->responseContains('&lt;img src=x onerror=alert(1)&gt;');
  }

  /**
   * Test the access and headers of the sandbox page.
   */
  public function testJsSandbox(): void {
    $this->drupalGet('admin/reports/integrations/IntegrationReportExample2/sandbox');
    $this->assertSession()->statusCodeEquals(403);

    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('admin/reports/integrations/IntegrationReportExample2/sandbox');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringStartsWith('sandbox allow-scripts;', (string) $this->getSession()->getResponseHeader('Content-Security-Policy'));
    $this->assertSession()->responseContains('integration_report_example/js/integration-report-example.js"></script>');

    $this->drupalGet('admin/reports/integrations/IntegrationReportExample1/sandbox');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/reports/integrations/<img src=x onerror=alert(1)>/sandbox');
    $this->assertSession()->statusCodeEquals(400);
    $this->assertSession()->responseNotContains('<img src=x onerror=alert(1)>');
  }

}
