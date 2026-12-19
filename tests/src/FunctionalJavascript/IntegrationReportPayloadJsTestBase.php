<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;

/**
 * Base class for tests that drive the payload test integration.
 *
 * @group integration_report
 */
#[Group('integration_report')]
abstract class IntegrationReportPayloadJsTestBase extends IntegrationReportJsTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['integration_report', 'integration_report_test'];

  /**
   * Selector of the row of the payload check.
   */
  protected const PAYLOAD_ROW = '[data-status-result="integration_report_test_payload/payload"]';

  /**
   * Selector of the row of the bystander check.
   */
  protected const BYSTANDER_ROW = '[data-status-result="integration_report_test_bystander/bystander"]';

  /**
   * Sets the payload, logs in and opens the report page.
   *
   * @param array<string, mixed> $payload
   *   The payload, as documented on the payload test integration.
   * @param array<int, string> $permissions
   *   Permissions of the viewer in addition to 'access integration report'.
   */
  protected function visitReportPage(array $payload, array $permissions = []): void {
    \Drupal::state()->set('integration_report_test.payload', $payload);

    $account = $this->drupalCreateUser(array_merge(['access integration report'], $permissions));
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('/admin/reports/integrations');
    $this->assertJsCondition('typeof Drupal.IntegrationReport !== "undefined"');
  }

  /**
   * Waits for the row of the payload check to receive its result.
   */
  protected function waitForPayloadResult(): void {
    $this->assertJsCondition('document.querySelector(' . json_encode(static::PAYLOAD_ROW) . ').classList.contains("status-report-complete")', 10000);
  }

  /**
   * Waits up to 1 second for any of the given window properties to be set.
   *
   * Error and load handlers of injected elements run asynchronously, so a
   * payload that executes sets its marker shortly after insertion.
   *
   * @param array<int, string> $markers
   *   Window property names.
   */
  protected function waitForMarkers(array $markers): void {
    $condition = implode(' || ', array_map(fn(string $marker): string => 'window.' . $marker . ' !== undefined', $markers));
    $this->getSession()->wait(1000, $condition);
  }

  /**
   * Asserts that no payload set its window marker.
   *
   * @param array<int, string> $markers
   *   Window property names.
   */
  protected function assertMarkersNotSet(array $markers): void {
    $set = array_values(array_filter($markers, fn(string $marker): bool => (bool) $this->getSession()->evaluateScript('window.' . $marker . ' !== undefined')));

    $this->assertSame([], $set, 'Payloads that ran on the report page.');
  }

  /**
   * Returns the 'aria-expanded' value of the toggle of a check or integration.
   *
   * @param string $selector
   *   The selector of the check or the integration.
   */
  protected function toggleState(string $selector): string {
    $script = 'document.querySelector(' . json_encode($selector) . ').querySelector(".integration-report-toggle").getAttribute("aria-expanded")';

    return (string) $this->getSession()->evaluateScript($script);
  }

  /**
   * Counts the elements in the page that match a selector.
   */
  protected function countElements(string $selector): int {
    return (int) $this->getSession()->evaluateScript('document.querySelectorAll(' . json_encode($selector) . ').length');
  }

}
