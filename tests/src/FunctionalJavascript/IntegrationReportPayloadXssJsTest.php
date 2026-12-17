<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that script payloads in integration data do not run on the report page.
 *
 * Each payload sets a window property when it runs. The data comes from the
 * checked service in a real integration, so none of it may run.
 *
 * @group integration_report
 */
#[Group('integration_report')]
#[RunTestsInSeparateProcesses]
class IntegrationReportPayloadXssJsTest extends IntegrationReportPayloadJsTestBase {

  /**
   * Tests payloads in step messages.
   *
   * Plain string messages are escaped by Twig. Markup messages reach the
   * page as HTML, and sanitizeHtml() strips them.
   */
  public function testStepMessagePayloadsDoNotRun(): void {
    $markers = ['xssPlainImg', 'xssMarkupImg', 'xssMarkupScript', 'xssMarkupLink', 'xssMarkupDiv', 'xssMarkupSvg', 'xssBreakout'];

    $this->visitReportPage([
      'success' => FALSE,
      'messages' => [
        '<img src="" onerror="window.xssPlainImg=1">',
      ],
      'markup_messages' => [
        '<img src="" onerror="window.xssMarkupImg=1">',
        '<script>window.xssMarkupScript=1</script>',
        '<a href="javascript:window.xssMarkupLink=1">Markup link</a>',
        '<div onmouseover="window.xssMarkupDiv=1">Markup div</div>',
        '<svg onload="window.xssMarkupSvg=1"></svg>',
        '</script><script>window.xssBreakout=1</script>',
      ],
    ]);
    $this->waitForPayloadResult();
    $this->waitForMarkers($markers);

    $this->assertMarkersNotSet($markers);
    $this->assertTrue($this->getSession()->evaluateScript('document.querySelector(\'iframe[src$="integration_report_test_payload/payload"]\').contentWindow.xssBreakout === undefined'), 'Payload closing the check page script did not run in the iframe.');

    $message = static::PAYLOAD_ROW . ' .status-report-message';
    $text = (string) $this->getSession()->evaluateScript('document.querySelector(' . json_encode($message) . ').textContent');
    $this->assertStringContainsString('<img src="" onerror="window.xssPlainImg=1">', $text, 'Plain string message is shown as text.');
    $this->assertStringContainsString('Markup link', $text);
    $this->assertStringContainsString('Markup div', $text);

    $this->assertSame(0, $this->countElements($message . ' img'));
    $this->assertSame(0, $this->countElements($message . ' script'));
    $this->assertSame(0, $this->countElements($message . ' svg'));
    $this->assertSame(0, $this->countElements($message . ' [onmouseover]'));
    $this->assertSame(0, $this->countElements($message . ' a[href^="javascript:"]'));
  }

  /**
   * Tests payloads in the build() markup.
   */
  public function testBuildMarkupPayloadsDoNotRun(): void {
    $markers = ['xssStatusScript', 'xssStatusImg', 'xssStatusSvg', 'xssStatusIframe', 'xssStatusDiv'];

    $this->visitReportPage([
      'build_markup' => implode('', [
        '<div class="status-page-safe">Safe <strong>footer</strong></div>',
        '<script>window.xssStatusScript=1</script>',
        '<img src="" onerror="window.xssStatusImg=1">',
        '<svg onload="window.xssStatusSvg=1"></svg>',
        '<iframe srcdoc="&lt;script&gt;parent.xssStatusIframe=1&lt;/script&gt;"></iframe>',
        '<div class="status-page-hover" onmouseover="window.xssStatusDiv=1">Hover</div>',
        '<a class="status-page-link" href="javascript:window.xssStatusLink=1">Status link</a>',
      ]),
    ]);
    $this->waitForPayloadResult();
    $this->waitForMarkers($markers);

    $this->assertMarkersNotSet($markers);

    $this->assertSame(1, $this->countElements('.status-page-safe strong'), 'Safe markup is kept.');
    $this->assertSame(1, $this->countElements('.status-page-hover'), 'Element with a stripped attribute is kept.');
    $this->assertSame(0, $this->countElements('.status-page-hover[onmouseover]'));
    $this->assertSame(0, $this->countElements('[onerror], [onload]'));
    $this->assertSame(0, $this->countElements('iframe[srcdoc]'));
    $this->assertSame(1, $this->countElements('a.status-page-link'), 'Link is kept.');
    $this->assertSame(0, $this->countElements('a[href^="javascript:"]'));
    $this->assertFalse($this->getSession()->evaluateScript('Array.from(document.scripts).some((script) => script.textContent.includes("xssStatus"))'), 'No inline payload script is in the page.');
  }

}
