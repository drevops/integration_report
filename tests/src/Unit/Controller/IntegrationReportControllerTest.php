<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Utility\UnroutedUrlAssemblerInterface;
use Drupal\integration_report\Controller\IntegrationReportController;
use Drupal\integration_report\IntegrationReportInterface;
use Drupal\integration_report\IntegrationReportManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests for the IntegrationReportController jsCallback and create factory.
 *
 * @covers \Drupal\integration_report\Controller\IntegrationReportController
 *
 * @group integration_report
 */
#[Group('integration_report')]
class IntegrationReportControllerTest extends UnitTestCase {

  /**
   * Mock logger captured by the test container.
   */
  protected LoggerInterface&MockObject $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerInterface::class);
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturn($this->logger);

    $path_validator = $this->createMock(PathValidatorInterface::class);
    $path_validator->method('getUrlIfValidWithoutAccessCheck')->willReturn(FALSE);

    $unrouted_url_assembler = $this->createMock(UnroutedUrlAssemblerInterface::class);
    $unrouted_url_assembler->method('assemble')->willReturnCallback(fn(string $uri): string => '/' . str_replace(['internal:/', 'base:'], '', $uri));

    $container = new ContainerBuilder();
    $container->set('logger.factory', $logger_factory);
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('url_generator', $this->createMock(UrlGeneratorInterface::class));
    $container->set('path.validator', $path_validator);
    $container->set('unrouted_url_assembler', $unrouted_url_assembler);
    \Drupal::setContainer($container);
  }

  /**
   * Test that jsCallback returns 200 with the report markup on success.
   */
  public function testJsCallbackSuccess(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('isUseCallback')->willReturn(TRUE);
    $report->method('menuCallback')->willReturn('<html>payload</html>');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->expects($this->once())
      ->method('findReport')
      ->with('TestClass')
      ->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsCallback('TestClass', Request::create('/'));

    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('<html>payload</html>', $response->getContent());
    $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
    $this->assertSame('no-cache', $response->headers->get('Pragma'));
    $this->assertSame('-1', $response->headers->get('Expires'));
  }

  /**
   * Test that jsCallback returns 400 and logs a warning on missing report.
   */
  public function testJsCallbackWarning(): void {
    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn(NULL);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with('Unable to instantiate status class @class in @handler.', ['@class' => 'Missing', '@handler' => 'JS callback']);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsCallback('Missing', Request::create('/'));

    $this->assertSame(400, $response->getStatusCode());
    $this->assertStringContainsString('Missing', (string) $response->getContent());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
  }

  /**
   * Test that jsCallback escapes the class name it reflects in the response.
   *
   * @dataProvider dataProviderJsCallbackEscapesClassName
   */
  #[DataProvider('dataProviderJsCallbackEscapesClassName')]
  public function testJsCallbackEscapesClassName(string $report_class, string $expected, string $unexpected): void {
    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->expects($this->once())->method('findReport')->with($report_class)->willReturn(NULL);

    $this->logger->expects($this->once())->method('warning')->with($this->anything(), ['@class' => $report_class, '@handler' => 'JS callback']);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsCallback($report_class, Request::create('/'));

    $this->assertSame(400, $response->getStatusCode());
    $this->assertStringContainsString($expected, (string) $response->getContent());
    $this->assertStringNotContainsString($unexpected, (string) $response->getContent());
  }

  /**
   * Data provider for testJsCallbackEscapesClassName().
   *
   * @return array<string, array<int, string>>
   *   Class name, escaped fragment expected and raw fragment rejected.
   */
  public static function dataProviderJsCallbackEscapesClassName(): array {
    return [
      'script tag' => ['<script>evil</script>', '&lt;script&gt;evil&lt;/script&gt;', '<script>'],
      'event handler' => ['<img src=x onerror=alert(1)>', '&lt;img src=x onerror=alert(1)&gt;', '<img'],
      'attribute quote' => ['"onmouseover="alert(1)', '&quot;onmouseover=&quot;alert(1)', '"onmouseover'],
    ];
  }

  /**
   * Test that jsCallback denies a report whose access() returns FALSE.
   */
  public function testJsCallbackDeniesInaccessibleReport(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(FALSE);
    $report->method('isUseCallback')->willReturn(TRUE);
    $report->expects($this->never())->method('menuCallback');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));

    $this->expectException(AccessDeniedHttpException::class);
    $controller->jsCallback('Denied', Request::create('/'));
  }

  /**
   * Test that jsCallback refuses a report that does not use the callback.
   */
  public function testJsCallbackRejectsReportWithoutCallback(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('isUseCallback')->willReturn(FALSE);
    $report->expects($this->never())->method('menuCallback');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));

    $this->expectException(NotFoundHttpException::class);
    $controller->jsCallback('NoCallback', Request::create('/'));
  }

  /**
   * Test that jsSandbox returns the sandbox page with its policy.
   */
  public function testJsSandboxSuccess(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn('https://cdn.example.com/check.js?a=1&b="2"');
    $report->method('getName')->willReturn('Sandbox <Report>');
    $report->expects($this->never())->method('menuCallback');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->expects($this->once())->method('findReport')->with('TestClass')->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsSandbox('TestClass');
    $content = (string) $response->getContent();

    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    $this->assertSame('no-cache', $response->headers->get('Pragma'));
    $this->assertSame('-1', $response->headers->get('Expires'));

    $this->assertStringContainsString('<title>Sandbox &lt;Report&gt;</title>', $content);
    $this->assertStringContainsString('<script src="https://cdn.example.com/check.js?a=1&amp;b=&quot;2&quot;"></script>', $content);
    $this->assertSame(1, preg_match('#<script>(.*?)</script>#s', $content, $matches));
    $this->assertStringContainsString('window.IntegrationReport', $matches[1]);
    $this->assertStringContainsString("type: 'IntegrationReportSandbox'", $matches[1]);

    $directives = array_map(trim(...), explode(';', (string) $response->headers->get('Content-Security-Policy')));
    $this->assertSame('sandbox allow-scripts', $directives[0]);
    $this->assertContains("default-src 'none'", $directives);
    $this->assertContains("script-src 'sha256-" . base64_encode(hash('sha256', $matches[1], TRUE)) . "' *", $directives);
    $this->assertContains("base-uri 'none'", $directives);
    $this->assertContains("form-action 'none'", $directives);
    $this->assertContains("frame-ancestors 'self'", $directives);
    $this->assertNotContains('allow-same-origin', $directives);
    $this->assertStringNotContainsString('unsafe-eval', (string) $response->headers->get('Content-Security-Policy'));
  }

  /**
   * Test that jsSandbox returns 400 and logs a warning on missing report.
   */
  public function testJsSandboxWarning(): void {
    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn(NULL);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with('Unable to instantiate status class @class in @handler.', ['@class' => '<b>Missing</b>', '@handler' => 'JS sandbox']);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsSandbox('<b>Missing</b>');

    $this->assertSame(400, $response->getStatusCode());
    $this->assertSame('Unable to instantiate status class &lt;b&gt;Missing&lt;/b&gt; in JS sandbox.', $response->getContent());
    $this->assertFalse($response->headers->has('Content-Security-Policy'));
  }

  /**
   * Test that jsSandbox denies a report whose access() returns FALSE.
   */
  public function testJsSandboxDeniesInaccessibleReport(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(FALSE);
    $report->method('getJs')->willReturn('/modules/example/js/example.js');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));

    $this->expectException(AccessDeniedHttpException::class);
    $controller->jsSandbox('Denied');
  }

  /**
   * Test that jsSandbox refuses a report without a script.
   *
   * @dataProvider dataProviderJsSandboxRejectsReportWithoutJs
   */
  #[DataProvider('dataProviderJsSandboxRejectsReportWithoutJs')]
  public function testJsSandboxRejectsReportWithoutJs(?string $js): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn($js);

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('findReport')->willReturn($report);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));

    $this->expectException(NotFoundHttpException::class);
    $controller->jsSandbox('NoJs');
  }

  /**
   * Data provider for testJsSandboxRejectsReportWithoutJs().
   *
   * @return array<string, array{string|null}>
   *   The js path of the report.
   */
  public static function dataProviderJsSandboxRejectsReportWithoutJs(): array {
    return [
      'null' => [NULL],
      'empty' => [''],
    ];
  }

  /**
   * Test the static factory builds the controller from container services.
   */
  public function testCreate(): void {
    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([]);
    $renderer = $this->createMock(RendererInterface::class);

    $container = $this->createMock(ContainerInterface::class);
    $container->method('get')->willReturnCallback(fn(string $id): ?MockObject => match ($id) {
      'integration_report.report_manager' => $manager,
      'renderer' => $renderer,
      default => NULL,
    }
);

    $controller = IntegrationReportController::create($container);
    $table = $controller->overview();
    $this->assertSame('table', $table['#theme']);
  }

  /**
   * Test overview returns the table skeleton when there are no reports.
   */
  public function testOverviewEmpty(): void {
    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertSame('table', $table['#theme']);
    $this->assertSame(['', 'Status type', 'Result'], $table['#header']);
    $this->assertSame([], $table['#rows']);
    $this->assertSame('', $table['#suffix']);
    $this->assertSame(['integration-report-table'], $table['#attributes']['class']);
    $this->assertSame(['integration_report/integration_report'], $table['#attached']['library']);
    $this->assertNotEmpty((string) $table['#empty']);
  }

  /**
   * Test overview skips reports whose access() returns FALSE.
   */
  public function testOverviewSkipsInaccessibleReports(): void {
    $allowed = $this->createMock(IntegrationReportInterface::class);
    $allowed->method('access')->willReturn(TRUE);
    $allowed->method('getJs')->willReturn(NULL);
    $allowed->method('isUseCallback')->willReturn(FALSE);
    $allowed->method('statusPage')->willReturn('');
    $allowed->method('getName')->willReturn('Allowed');
    $allowed->method('getDescription')->willReturn('Allowed Description');

    $denied = $this->createMock(IntegrationReportInterface::class);
    $denied->method('access')->willReturn(FALSE);
    $denied->expects($this->never())->method('getJs');
    $denied->expects($this->never())->method('getLibraries');
    $denied->expects($this->never())->method('isUseCallback');
    $denied->expects($this->never())->method('statusPage');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$allowed, $denied]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertCount(1, $table['#rows']);
  }

  /**
   * Test overview loads a report script in a sandboxed iframe.
   */
  public function testOverviewAttachesSandboxFrame(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn('/modules/example/js/example.js');
    $report->method('isUseCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn('');
    $report->method('getName')->willReturn('JS Report');
    $report->method('getDescription')->willReturn('Has JS');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->expects($this->never())->method('render');

    $controller = new IntegrationReportController($manager, $renderer);
    $table = $controller->overview();

    $suffix = (string) $table['#suffix'];
    $class_name = (new \ReflectionClass($report))->getShortName();
    $this->assertSame(sprintf('<div class="integration-report-debug-result" data-debug-result="%1$s"><strong>Content debug for JS Report</strong><br/><iframe sandbox="allow-scripts" data-report-sandbox="%1$s" src="/admin/reports/integrations/%1$s/sandbox"></iframe></div>', $class_name), $suffix);
    $this->assertStringNotContainsString('<script', $suffix);
    $this->assertStringNotContainsString('example.js', $suffix);
  }

  /**
   * Test overview leaves out the sandboxed iframe for an empty js path.
   */
  public function testOverviewSkipsSandboxFrameForEmptyJs(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn('');
    $report->method('isUseCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn('');
    $report->method('getName')->willReturn('Empty JS Report');
    $report->method('getDescription')->willReturn('Has an empty js path');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertSame('', (string) $table['#suffix']);
  }

  /**
   * Test overview attaches the libraries of every accessible report once.
   */
  public function testOverviewAttachesLibraries(): void {
    $first = $this->createMock(IntegrationReportInterface::class);
    $first->method('access')->willReturn(TRUE);
    $first->method('getLibraries')->willReturn(['my_module/first', 'my_module/shared']);
    $first->method('statusPage')->willReturn('');
    $first->method('getName')->willReturn('First');
    $first->method('getDescription')->willReturn('First');

    $second = $this->createMock(IntegrationReportInterface::class);
    $second->method('access')->willReturn(TRUE);
    $second->method('getLibraries')->willReturn(['my_module/shared', 'integration_report/integration_report']);
    $second->method('statusPage')->willReturn('');
    $second->method('getName')->willReturn('Second');
    $second->method('getDescription')->willReturn('Second');

    $denied = $this->createMock(IntegrationReportInterface::class);
    $denied->method('access')->willReturn(FALSE);
    $denied->method('getLibraries')->willReturn(['my_module/denied']);

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$first, $second, $denied]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertSame(['integration_report/integration_report', 'my_module/first', 'my_module/shared'], $table['#attached']['library']);
  }

  /**
   * Test overview appends an iframe when a report uses the callback flow.
   */
  public function testOverviewAttachesIframeWhenCallback(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn(NULL);
    $report->method('isUseCallback')->willReturn(TRUE);
    $report->method('isSecureCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn('');
    $report->method('getName')->willReturn('Iframe Report');
    $report->method('getDescription')->willReturn('Has iframe');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $suffix = (string) $table['#suffix'];
    $this->assertStringContainsString('<iframe', $suffix);
    $this->assertStringContainsString('integration-report-debug-result', $suffix);
    $this->assertStringContainsString('/admin/reports/integrations/', $suffix);
  }

  /**
   * Test overview filters report statusPage() markup into the table suffix.
   *
   * @param string $markup
   *   The markup that statusPage() returns.
   * @param array<int, string> $expected
   *   Strings the suffix contains.
   * @param array<int, string> $unexpected
   *   Strings the suffix does not contain.
   *
   * @dataProvider dataProviderOverviewFiltersStatusPageMarkup
   */
  #[DataProvider('dataProviderOverviewFiltersStatusPageMarkup')]
  public function testOverviewFiltersStatusPageMarkup(string $markup, array $expected, array $unexpected): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn(NULL);
    $report->method('isUseCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn($markup);
    $report->method('getName')->willReturn('Status Page Report');
    $report->method('getDescription')->willReturn('Has status page');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $suffix = (string) $table['#suffix'];

    foreach ($expected as $string) {
      $this->assertStringContainsString($string, $suffix);
    }

    foreach ($unexpected as $string) {
      $this->assertStringNotContainsString($string, $suffix);
    }
  }

  /**
   * Data provider for testOverviewFiltersStatusPageMarkup().
   *
   * @return array<string, array{string, array<int, string>, array<int, string>}>
   *   The statusPage() markup, and the strings the suffix does and does not
   *   contain.
   */
  public static function dataProviderOverviewFiltersStatusPageMarkup(): array {
    return [
      'plain markup' => ['<div class="custom-marker">extra <strong>bold</strong></div>', ['<div class="custom-marker">extra <strong>bold</strong></div>'], []],
      'link' => ['<a href="https://example.com/status">Status</a>', ['<a href="https://example.com/status">Status</a>'], []],
      'script element' => ['<div>before</div><script>window.xss = 1;</script>', ['<div>before</div>'], ['<script']],
      'script element with src' => ['<script src="https://attacker.example/x.js"></script>', [], ['<script', 'attacker.example']],
      'event attribute' => ['<img src="/logo.png" onerror="window.xss = 1">', ['<img src="/logo.png"'], ['onerror']],
      'event attribute on allowed tag' => ['<div onmouseover="window.xss = 1">hover</div>', ['<div>hover</div>'], ['onmouseover']],
      'javascript url' => ['<a href="javascript:window.xss = 1">link</a>', ['link'], ['javascript:']],
      'iframe' => ['<iframe src="https://attacker.example"></iframe>', [], ['<iframe']],
      'style element' => ['<style>body { display: none; }</style>', [], ['<style']],
      'style attribute' => ['<div style="display: none">hidden</div>', ['<div>hidden</div>'], ['style=']],
      'form' => ['<form action="https://attacker.example"><input name="q"></form>', [], ['<form', '<input']],
      'escaped text' => ['<p>&lt;script&gt;</p>', ['<p>&lt;script&gt;</p>'], ['<script']],
    ];
  }

  /**
   * Test overview keeps the module-built iframes outside the filter.
   */
  public function testOverviewFiltersOnlyStatusPageMarkup(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn('/modules/example/js/example.js');
    $report->method('isUseCallback')->willReturn(TRUE);
    $report->method('isSecureCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn('<div class="custom-marker">extra</div><script>window.xss = 1;</script><iframe src="https://attacker.example"></iframe>');
    $report->method('getName')->willReturn('Mixed Report');
    $report->method('getDescription')->willReturn('Has script, iframe and status page');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $suffix = (string) $table['#suffix'];
    $this->assertStringContainsString('<iframe src="/admin/reports/integrations/', $suffix);
    $this->assertStringContainsString('<iframe sandbox="allow-scripts" data-report-sandbox="', $suffix);
    $this->assertStringContainsString('<div class="custom-marker">extra</div>', $suffix);
    $this->assertSame(0, substr_count($suffix, '<script'));
    $this->assertSame(2, substr_count($suffix, '<iframe'));
    $this->assertStringNotContainsString('attacker.example', $suffix);
  }

  /**
   * Test overview collects the markup of every report into 1 suffix.
   */
  public function testOverviewCollectsStatusPageMarkupOfEveryReport(): void {
    $reports = [];

    foreach (['first', 'second'] as $name) {
      $report = $this->createMock(IntegrationReportInterface::class);
      $report->method('access')->willReturn(TRUE);
      $report->method('getJs')->willReturn(NULL);
      $report->method('isUseCallback')->willReturn(FALSE);
      $report->method('statusPage')->willReturn('<div class="marker-' . $name . '">' . $name . '</div>');
      $report->method('getName')->willReturn($name);
      $report->method('getDescription')->willReturn($name);
      $reports[] = $report;
    }

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn($reports);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertInstanceOf(MarkupInterface::class, $table['#suffix']);
    $this->assertSame('<div class="marker-first">first</div><div class="marker-second">second</div>', (string) $table['#suffix']);
  }

  /**
   * Test overview builds a row with the expected class name and markers.
   */
  public function testOverviewBuildsRowStructure(): void {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('access')->willReturn(TRUE);
    $report->method('getJs')->willReturn(NULL);
    $report->method('isUseCallback')->willReturn(FALSE);
    $report->method('statusPage')->willReturn('');
    $report->method('getName')->willReturn('Row Report');
    $report->method('getDescription')->willReturn('Row Description');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$report]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertCount(1, $table['#rows']);
    $row = $table['#rows'][0];
    $this->assertSame(['warning'], $row['class']);
    $short_name = (new \ReflectionClass($report))->getShortName();
    $this->assertSame($short_name, $row['data-status-result']);
    $this->assertCount(3, $row['data']);
    $this->assertStringContainsString('ajax-progress-throbber', (string) $row['data'][0]['data']);
    $this->assertStringContainsString('Row Report', (string) $row['data'][1]['data']);
    $this->assertStringContainsString('Row Description', (string) $row['data'][1]['data']);
    $this->assertNotEmpty((string) $row['data'][2]['data']);
  }

}
