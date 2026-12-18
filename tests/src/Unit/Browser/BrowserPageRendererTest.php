<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Browser;

use Drupal\Core\Render\AttachmentsResponseProcessorInterface;
use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Render\MainContent\MainContentRendererInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Browser\BrowserPageRenderer;
use Drupal\integration_report\Definition\BrowserDefinition;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests the BrowserPageRenderer.
 *
 * @covers \Drupal\integration_report\Browser\BrowserPageRenderer
 *
 * @group integration_report
 */
#[Group('integration_report')]
class BrowserPageRendererTest extends UnitTestCase {

  /**
   * Test that the full page renders and processes as the anonymous user.
   */
  public function testAnonymousPage(): void {
    $switcher = $this->createMock(AccountSwitcherInterface::class);
    $switcher->expects($this->once())->method('switchTo')->with($this->isInstanceOf(AnonymousUserSession::class));
    $switcher->expects($this->once())->method('switchBack');

    $html_renderer = $this->createMock(MainContentRendererInterface::class);
    $html_renderer->expects($this->once())->method('renderResponse')->willReturnCallback(function (array $content): HtmlResponse {
      $this->assertSame(['integration_report/browser'], $content['#attached']['library']);
      $this->assertSame([
        'check' => 'stripe/checkout',
        'script' => '/check.js',
        'data' => ['key' => 'public'],
      ], $content['#attached']['drupalSettings']['integrationReport']['browser']);

      return new HtmlResponse('unprocessed');
    });

    $processor = $this->createMock(AttachmentsResponseProcessorInterface::class);
    $processor->expects($this->once())->method('processAttachments')->willReturn(new HtmlResponse('processed'));

    $renderer = new BrowserPageRenderer($switcher, $this->createMock(RendererInterface::class), $html_renderer, $processor);
    $data = new class() implements \JsonSerializable {

      /**
       * {@inheritdoc}
       *
       * @return array<string, string>
       *   The data.
       */
      public function jsonSerialize(): array {
        return ['key' => 'public'];
      }

    };
    $check = $this->createBrowserCheck(new BrowserDefinition('/check.js', BrowserPage::Anonymous, $data));

    $this->assertSame('processed', $renderer->render($this->createIntegration(), $check, Request::create('/'), $this->createMock(RouteMatchInterface::class)));
  }

  /**
   * Test that the account switches back when rendering fails.
   */
  public function testSwitchesBackOnFailure(): void {
    $switcher = $this->createMock(AccountSwitcherInterface::class);
    $switcher->expects($this->once())->method('switchTo');
    $switcher->expects($this->once())->method('switchBack');

    $html_renderer = $this->createMock(MainContentRendererInterface::class);
    $html_renderer->method('renderResponse')->willReturn(new Response('not HTML'));

    $renderer = new BrowserPageRenderer($switcher, $this->createMock(RendererInterface::class), $html_renderer, $this->createMock(AttachmentsResponseProcessorInterface::class));
    $check = $this->createBrowserCheck(new BrowserDefinition('/check.js', BrowserPage::Anonymous));

    $this->expectException(\UnexpectedValueException::class);
    $renderer->render($this->createIntegration(), $check, Request::create('/'), $this->createMock(RouteMatchInterface::class));
  }

  /**
   * Test that a server check is rejected before the account switches.
   */
  public function testRejectsServerCheck(): void {
    $switcher = $this->createMock(AccountSwitcherInterface::class);
    $switcher->expects($this->never())->method('switchTo');

    $renderer = new BrowserPageRenderer($switcher, $this->createMock(RendererInterface::class), $this->createMock(MainContentRendererInterface::class), $this->createMock(AttachmentsResponseProcessorInterface::class));

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Check "checkout" does not run in the browser.');
    $renderer->render($this->createIntegration(), $this->createBrowserCheck(NULL), Request::create('/'), $this->createMock(RouteMatchInterface::class));
  }

  /**
   * Creates an integration with the plugin ID 'stripe'.
   */
  protected function createIntegration(): IntegrationInterface {
    $integration = $this->createMock(IntegrationInterface::class);
    $integration->method('getPluginId')->willReturn('stripe');

    return $integration;
  }

  /**
   * Creates the 'checkout' check.
   *
   * @param \Drupal\integration_report\Definition\BrowserDefinition|null $browser
   *   How the check runs in the browser, or NULL for a server check.
   */
  protected function createBrowserCheck(?BrowserDefinition $browser): CheckDefinition {
    return new CheckDefinition('checkout', 'Checkout', '', [], CheckDefinition::DEFAULT_SLOW_AFTER, TRUE, $browser);
  }

}
