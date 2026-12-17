<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests what a script loaded through the 'js' setting can do.
 *
 * The script runs in the report page with the viewer's session, and the
 * module does not restrict it. These tests record that trust boundary: a
 * 'js' URL that points at a 3rd-party host gives that host the viewer's
 * permissions while the page is open.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportJsSettingJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Tests that the script acts with the viewer's session.
   *
   * The session cookie is HttpOnly, so the script cannot read it. The browser
   * still sends the cookie with the script's requests, so the script submits
   * an admin form as the viewer.
   */
  public function testScriptActsWithViewerSession(): void {
    $this->visitReportPage(['js' => 'act-as-admin.js'], ['administer users']);

    $this->assertJsCondition('window.integrationReportTestAttack.created === true || window.integrationReportTestAttack.error !== null', 10000);
    $this->assertNull($this->getSession()->evaluateScript('window.integrationReportTestAttack.error'));

    $this->assertFalse($this->getSession()->evaluateScript('window.integrationReportTestAttack.cookieHasSession'), 'The script cannot read the session cookie.');

    $accounts = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => 'integration_report_attacker']);
    $this->assertCount(1, $accounts, 'The script created a user account with the viewer session.');
  }

  /**
   * Tests that the script posts a result for another report.
   *
   * The script runs in the page origin, so the message handler accepts its
   * messages as report results.
   */
  public function testScriptForgesAnotherReportResult(): void {
    $this->visitReportPage(['js' => 'forge-result.js']);

    $this->assertJsCondition('document.querySelector(' . json_encode(static::BYSTANDER_ROW) . ').classList.contains("ok")', 5000);
    $this->assertStringContainsString('Forged by the report script', $this->getSession()->getPage()->find('css', static::BYSTANDER_ROW . ' .status-report-message')->getText());
  }

}
