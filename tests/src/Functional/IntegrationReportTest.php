<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\BrowserTestBase;

/**
 * Tests the report page and the check route.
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
  protected static $modules = ['integration_report', 'integration_report_example', 'integration_report_test'];

  /**
   * Test the report page lists integrations and checks for permitted users.
   */
  public function testReportPage(): void {
    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/payload');
    $this->assertSession()->statusCodeEquals(403);

    $this->logInWithPermission();

    $this->drupalGet('/admin/reports/integrations');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Example site');
    $this->assertSession()->pageTextContains('Checks example.com with shipped and custom steps.');
    $this->assertSession()->pageTextContains('Home page');
    $this->assertSession()->pageTextContains('The home page answers and shows its heading.');
    $this->assertSession()->pageTextContains('Example with a library');

    $this->assertSession()->elementsCount('css', 'tr.integration-report-integration', 4);
    $this->assertSession()->elementsCount('css', 'tr[data-status-result]', 5);
    $this->assertSession()->elementExists('css', 'tr[data-status-result="integration_report_example_site/home_page"]');
    $this->assertSession()->elementExists('css', 'tr[data-status-result="integration_report_example_site/content_type"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_example_site/home_page"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_test_payload/payload"]');
    $this->assertSession()->elementExists('css', 'script[src*="integration_report_example/js/integration-report-example.js"]');
    $this->assertSession()->pageTextContains('Optional footer markup from the example site integration');
  }

  /**
   * Test the check route posts the step results of the check.
   */
  public function testCheckRoute(): void {
    $this->logInWithPermission();
    \Drupal::state()->set('integration_report_test.payload', ['messages' => ['Endpoint answered.'], 'success' => FALSE]);

    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/payload');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains('"id":"integration_report_test_payload\/payload"');
    $this->assertSession()->responseContains('"status":"fail"');
    $this->assertSession()->responseContains('Endpoint answered.');
    $this->assertSession()->responseContains('The payload failed the check.');
  }

  /**
   * Test the check route for unknown and inaccessible checks.
   */
  public function testCheckRouteErrors(): void {
    $this->logInWithPermission();

    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/missing');
    $this->assertSession()->statusCodeEquals(404);

    \Drupal::state()->set('integration_report_test.payload', ['check_access' => FALSE]);
    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/payload');
    $this->assertSession()->statusCodeEquals(403);

    \Drupal::state()->set('integration_report_test.payload', ['access' => FALSE]);
    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/payload');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Test that the check route does not reflect an unknown ID as markup.
   */
  public function testCheckRouteUnknownIntegrationIsEscaped(): void {
    $this->logInWithPermission();

    $this->drupalGet('admin/reports/integrations/<img src=x onerror=alert(1)>/payload');
    $this->assertSession()->statusCodeEquals(400);
    $this->assertSession()->responseNotContains('<img src=x onerror=alert(1)>');
    $this->assertSession()->responseContains('&lt;img src=x onerror=alert(1)&gt;');
  }

  /**
   * Logs in a user with the 'access integration report' permission.
   */
  protected function logInWithPermission(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);
  }

}
