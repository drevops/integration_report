<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Render\Markup;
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
      ->with('Unable to instantiate status class @class in JS callback.', ['@class' => 'Missing']);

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

    $this->logger->expects($this->once())->method('warning')->with($this->anything(), ['@class' => $report_class]);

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
    $denied->expects($this->never())->method('isUseCallback');
    $denied->expects($this->never())->method('statusPage');

    $manager = $this->createMock(IntegrationReportManagerInterface::class);
    $manager->method('getReports')->willReturn([$allowed, $denied]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $table = $controller->overview();

    $this->assertCount(1, $table['#rows']);
  }

  /**
   * Test overview appends inline JS when a report exposes a js path.
   */
  public function testOverviewAttachesJsScript(): void {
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
    $renderer->method('render')->willReturn(Markup::create('<script src="/modules/example/js/example.js"></script>'));

    $controller = new IntegrationReportController($manager, $renderer);
    $table = $controller->overview();

    $this->assertStringContainsString('<script', (string) $table['#suffix']);
    $this->assertStringContainsString('/modules/example/js/example.js', (string) $table['#suffix']);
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
   * Test overview keeps the module-built script and iframe outside the filter.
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

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('render')->willReturn(Markup::create('<script type="text/javascript" src="/modules/example/js/example.js"></script>'));

    $controller = new IntegrationReportController($manager, $renderer);
    $table = $controller->overview();

    $suffix = (string) $table['#suffix'];
    $this->assertStringContainsString('<script type="text/javascript" src="/modules/example/js/example.js"></script>', $suffix);
    $this->assertStringContainsString('<iframe src="/admin/reports/integrations/', $suffix);
    $this->assertStringContainsString('<div class="custom-marker">extra</div>', $suffix);
    $this->assertSame(1, substr_count($suffix, '<script'));
    $this->assertSame(1, substr_count($suffix, '<iframe'));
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
