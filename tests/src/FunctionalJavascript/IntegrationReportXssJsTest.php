<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests XSS protection in the postMessage handling of the report page.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportXssJsTest extends IntegrationReportJsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_example'];

  /**
   * Tests that XSS payloads in postMessage data are sanitized.
   */
  public function testPostMessageXssSanitization(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');

    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');

    // An empty 'src' fails without a network request, so an unsanitized
    // 'onerror' handler runs before the assertion below.
    $this->getSession()->executeScript(<<<JS
      window.postMessage({
        type: 'IntegrationReportHandler',
        status: 'pass',
        id: 'integration_report_example_site/home_page',
        message: '<ul><li>Safe item</li></ul><img src="" onerror="window.xssExecuted=true"><script>window.xssExecuted=true</script>',
        time: 100
      }, window.location.origin);
    JS);

    $this->assertJsCondition('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").textContent.includes("Safe item")', 5000);

    $xss_executed = $this->getSession()->evaluateScript('window.xssExecuted === true');
    $this->assertFalse($xss_executed, 'XSS payload in message did not execute.');

    $message_html = $this->getSession()->evaluateScript('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").innerHTML');
    $this->assertStringNotContainsString('<img', $message_html, 'img tag was stripped.');
    $this->assertStringNotContainsString('<script', $message_html, 'script tag was stripped.');
    $this->assertStringNotContainsString('onerror', $message_html, 'Event handler was stripped.');

    $this->assertStringContainsString('<ul>', $message_html, 'Safe ul tag was preserved.');
    $this->assertStringContainsString('<li>', $message_html, 'Safe li tag was preserved.');
    $this->assertStringContainsString('Safe item', $message_html, 'Safe text content was preserved.');
  }

  /**
   * Tests that postMessage from a different origin is rejected.
   */
  public function testPostMessageOriginValidation(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');

    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');

    // dispatchEvent() runs the listener at once with a forged origin, and
    // postMessage() delivers later, so the same-origin marker arrives after
    // the forged message was handled.
    $this->getSession()->executeScript(<<<JS
      window.dispatchEvent(new MessageEvent('message', {
        origin: 'https://attacker.example',
        data: {
          type: 'IntegrationReportHandler',
          status: 'pass',
          id: 'integration_report_example_site/home_page',
          message: 'cross-origin-marker',
          time: 50
        }
      }));
      window.postMessage({
        type: 'IntegrationReportHandler',
        status: 'pass',
        id: 'integration_report_example_site/home_page',
        message: 'same-origin-marker',
        time: 50
      }, window.location.origin);
    JS);

    $this->assertJsCondition('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").textContent.includes("same-origin-marker")', 5000);

    $response = $this->getSession()->evaluateScript('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").textContent');
    $this->assertStringNotContainsString('cross-origin-marker', $response, 'Cross-origin message was rejected.');
  }

  /**
   * Tests that the response text uses safe text insertion.
   */
  public function testResponseTextSanitization(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');

    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');

    $this->getSession()->executeScript(<<<JS
      window.postMessage({
        type: 'IntegrationReportHandler',
        status: 'pass',
        id: 'integration_report_example_site/content_type',
        message: 'test',
        time: '<img src=x onerror="window.xssTime=true">'
      }, window.location.origin);
    JS);

    $this->assertJsCondition('document.querySelector("[data-status-result=\'integration_report_example_site/content_type\'] .status-report-response").textContent.includes("NaN")', 5000);

    $xss_time = $this->getSession()->evaluateScript('window.xssTime === true');
    $this->assertFalse($xss_time, 'XSS payload in time did not execute.');

    // Verify the response text is safe (NaN for non-numeric time).
    $response_text = $this->getSession()->evaluateScript('document.querySelector("[data-status-result=\'integration_report_example_site/content_type\'] .status-report-response").textContent');
    $this->assertStringNotContainsString('<img', $response_text, 'Response text does not contain HTML.');
  }

  /**
   * Tests that safe HTML from Drupal item_list renders correctly.
   */
  public function testSafeHtmlPreserved(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');

    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');

    $this->getSession()->executeScript(<<<JS
      window.postMessage({
        type: 'IntegrationReportHandler',
        status: 'pass',
        id: 'integration_report_example_site/home_page',
        message: '<div class="item-list"><ul><li>Check 1 <strong>passed</strong>.</li><li>Check 2 <em>warning</em>.</li></ul></div>',
        time: 50
      }, window.location.origin);
    JS);

    $this->assertJsCondition('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").textContent.includes("Check 2")', 5000);

    $message_html = $this->getSession()->evaluateScript('document.querySelector("[data-status-result=\'integration_report_example_site/home_page\'] .status-report-message").innerHTML');

    $this->assertStringContainsString('<ul>', $message_html, 'ul tag preserved.');
    $this->assertStringContainsString('<li>', $message_html, 'li tag preserved.');
    $this->assertStringContainsString('<strong>', $message_html, 'strong tag preserved.');
    $this->assertStringContainsString('<em>', $message_html, 'em tag preserved.');
    $this->assertStringContainsString('Check 1', $message_html, 'Text content preserved.');
    $this->assertStringContainsString('Check 2', $message_html, 'Text content preserved.');
  }

  /**
   * Tests that event handler attributes are stripped from allowed tags.
   */
  public function testEventHandlerAttributesStripped(): void {
    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');

    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');

    $this->getSession()->executeScript(<<<JS
      window.postMessage({
        type: 'IntegrationReportHandler',
        status: 'pass',
        id: 'integration_report_example_site/content_type',
        message: '<ul onmouseover="window.xssEvent=true"><li onclick="window.xssEvent=true">Item</li></ul>',
        time: 50
      }, window.location.origin);
    JS);

    $this->assertJsCondition('document.querySelector("[data-status-result=\'integration_report_example_site/content_type\'] .status-report-message").textContent.includes("Item")', 5000);

    $xss_event = $this->getSession()->evaluateScript('window.xssEvent === true');
    $this->assertFalse($xss_event, 'Event handler XSS did not execute.');

    $message_html = $this->getSession()->evaluateScript('document.querySelector("[data-status-result=\'integration_report_example_site/content_type\'] .status-report-message").innerHTML');
    $this->assertStringNotContainsString('onmouseover', $message_html, 'onmouseover attribute stripped.');
    $this->assertStringNotContainsString('onclick', $message_html, 'onclick attribute stripped.');
    $this->assertStringContainsString('<ul>', $message_html, 'ul tag preserved.');
    $this->assertStringContainsString('<li>', $message_html, 'li tag preserved.');
    $this->assertStringContainsString('Item', $message_html, 'Text content preserved.');
  }

}
