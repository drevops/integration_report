<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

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
    $this->assertSession()->pageTextContains('Example browser check');

    $this->assertSession()->elementsCount('css', 'tr.integration-report-integration', 4);
    $this->assertSession()->elementsCount('css', 'tr[data-status-result]', 5);
    $this->assertSession()->elementExists('css', 'tr[data-status-result="integration_report_example_site/home_page"]');
    $this->assertSession()->elementExists('css', 'tr[data-status-result="integration_report_example_site/content_type"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_example_site/home_page"]');
    $this->assertSession()->elementExists('css', 'iframe[src$="/admin/reports/integrations/integration_report_test_payload/payload"]');
    $this->assertSession()->elementExists('css', 'iframe[sandbox="allow-scripts"][data-browser-check="integration_report_example_browser/echo"][src$="/admin/reports/integrations/integration_report_example_browser/echo/browser"]');
    $this->assertSession()->elementNotExists('css', 'script[src*="example-browser-check.js"]');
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
   * Test the browser page of a browser check in both page modes.
   */
  #[DataProvider('dataProviderBrowserPage')]
  public function testBrowserPage(string $page): void {
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js', 'browser_page' => $page]);
    $path = 'admin/reports/integrations/integration_report_test_payload/browser/browser';

    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(403);

    $this->logInWithPermission();
    $this->drupalGet($path);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame("sandbox allow-scripts; frame-ancestors 'self'; form-action 'none'; base-uri 'none'; object-src 'none'", $this->getSession()->getResponseHeader('Content-Security-Policy'));
    $this->assertStringContainsString('no-cache', (string) $this->getSession()->getResponseHeader('Cache-Control'));
    $this->assertSession()->responseContains('integration-report-browser.js');
    $this->assertSession()->responseNotContains('<head-placeholder');

    $settings = $this->getDrupalSettings();
    $this->assertSame(0, $settings['user']['uid'], 'The page renders for an anonymous visitor.');
    $this->assertSame('integration_report_test_payload/browser', $settings['integrationReport']['browser']['check']);
    $this->assertStringEndsWith('/integration_report_test/js/marker.js', $settings['integrationReport']['browser']['script']);
    $this->assertSame(['marker' => 'from-php'], $settings['integrationReport']['browser']['data']);
  }

  /**
   * Data provider for testBrowserPage().
   *
   * @return array<string, array{string}>
   *   The page mode.
   */
  public static function dataProviderBrowserPage(): array {
    return [
      'minimal' => ['minimal'],
      'anonymous' => ['anonymous'],
    ];
  }

  /**
   * Test the browser page for unknown, server and inaccessible checks.
   */
  public function testBrowserPageErrors(): void {
    $this->logInWithPermission();
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js']);

    $this->drupalGet('admin/reports/integrations/missing/browser/browser');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/payload/browser');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/browser');
    // The server check route does not run a browser check.
    $this->assertSession()->statusCodeEquals(404);

    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js', 'access' => FALSE]);
    $this->drupalGet('admin/reports/integrations/integration_report_test_payload/browser/browser');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Test the server call route.
   *
   * @param string $name
   *   The name of the server call.
   * @param string $body
   *   The request body.
   * @param int $status
   *   The expected status code.
   * @param array<string, mixed> $json
   *   The expected JSON answer.
   */
  #[DataProvider('dataProviderServerCall')]
  public function testServerCall(string $name, string $body, int $status, array $json): void {
    $this->logInWithPermission();
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js']);

    $response = $this->postServerCall('integration_report_test_payload', 'browser', $name, $body);

    $this->assertSame($status, $response->getStatusCode());
    $this->assertSame($json, json_decode((string) $response->getBody(), TRUE));
  }

  /**
   * Data provider for testServerCall().
   *
   * @return array<string, array{string, string, int, array<string, mixed>}>
   *   The name, the body, the expected status code and the expected JSON.
   */
  public static function dataProviderServerCall(): array {
    return [
      'listed call' => ['echo', '{"value":"ping","count":2}', 200, ['echo' => ['value' => 'ping', 'count' => 2]]],
      'empty body' => ['echo', '', 200, ['echo' => []]],
      'numeric keys' => ['echo', '{"0":"zero","1":"one"}', 200, ['echo' => ['zero', 'one']]],
      'empty list' => ['echo', '[]', 400, ['error' => 'The server call payload must be a JSON object.']],
      'scalar' => ['echo', '42', 400, ['error' => 'The server call payload must be a JSON object.']],
      'handler throws' => ['throw', '{}', 500, ['error' => 'The server call failed. The site log has the details.']],
      'answer is not valid UTF-8' => ['bad_utf8', '{}', 500, ['error' => 'The server call failed. The site log has the details.']],
      'unlisted call' => ['unlisted', '{}', 404, ['error' => 'The check has no such server call.']],
      'invalid name' => ['Bad-Name', '{}', 400, ['error' => 'The server call name is invalid.']],
      'list payload' => ['echo', '[1,2]', 400, ['error' => 'The server call payload must be a JSON object.']],
      'invalid JSON' => ['echo', '{not json', 400, ['error' => 'The server call payload must be a JSON object.']],
      'too large' => ['echo', '{"value":"' . str_repeat('a', 65536) . '"}', 400, ['error' => 'The server call payload is too large.']],
    ];
  }

  /**
   * Test that the server call route needs the permission and a CSRF token.
   */
  public function testServerCallAccess(): void {
    \Drupal::state()->set('integration_report_test.payload', ['browser' => 'marker.js']);

    $this->assertSame(403, $this->postServerCall('integration_report_test_payload', 'browser', 'echo', '{}', FALSE)->getStatusCode(), 'Anonymous users are denied.');

    $this->logInWithPermission();

    $this->assertSame(403, $this->postServerCall('integration_report_test_payload', 'browser', 'echo', '{}', FALSE)->getStatusCode(), 'A request without a CSRF token is denied.');
    $this->assertSame(404, $this->postServerCall('integration_report_test_payload', 'payload', 'echo', '{}')->getStatusCode(), 'A server check takes no server calls.');

    \Drupal::state()->set('integration_report_test.catch_all', TRUE);
    $response = $this->postServerCall('integration_report_test_catch_all', 'catch_all', 'anything', '{}');
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame(['check' => 'catch_all', 'name' => 'anything'], json_decode((string) $response->getBody(), TRUE));

    \Drupal::state()->set('integration_report_test.catch_all', FALSE);
    $this->assertSame(403, $this->postServerCall('integration_report_test_catch_all', 'catch_all', 'anything', '{}')->getStatusCode(), 'An integration without access is denied.');
  }

  /**
   * Posts a server call with the session of the logged-in user.
   *
   * @param string $integration
   *   The integration plugin ID.
   * @param string $check
   *   The check ID.
   * @param string $name
   *   The name of the server call.
   * @param string $body
   *   The request body.
   * @param bool $with_token
   *   Whether to send the CSRF token of the session.
   */
  protected function postServerCall(string $integration, string $check, string $name, string $body, bool $with_token = TRUE): ResponseInterface {
    $headers = ['Content-Type' => 'application/json'];

    if ($with_token) {
      $headers['X-CSRF-Token'] = $this->drupalGet('session/token');
    }

    return $this->getHttpClient()->request('POST', $this->buildUrl('admin/reports/integrations/' . $integration . '/' . $check . '/server-call/' . $name), [
      'body' => $body,
      'headers' => $headers,
      'cookies' => $this->getSessionCookies(),
      'http_errors' => FALSE,
    ]);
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
