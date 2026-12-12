<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Smoke test validating the WebDriver and screenshot pipeline.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportSmokeJsTest extends IntegrationReportJsTestBase {

  /**
   * Tests WebDriver connectivity and screenshot generation.
   */
  public function testSmokeWebDriver(): void {
    $this->drupalGet('/user/login');
    $this->createAutoScreenshot();

    $account = $this->drupalCreateUser(['access integration report']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('<front>');
    $this->createAutoScreenshot();

    $this->assertJsCondition('typeof Drupal !== "undefined" && typeof Drupal.behaviors !== "undefined"');
  }

}
