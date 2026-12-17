<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Psr\Log\LogLevel;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\integration_report\Controller\IntegrationReportController;
use Drupal\integration_report\IntegrationReportInterface;
use Drupal\integration_report\IntegrationReportPluginManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tests for the IntegrationReportController.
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
   * Options that the URL generator received, keyed by report ID.
   *
   * @var array<string, array<string, mixed>>
   */
  protected array $urlOptions = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerInterface::class);
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturn($this->logger);

    $url_generator = $this->createMock(UrlGeneratorInterface::class);
    $url_generator->method('generateFromRoute')->willReturnCallback(function (string $route, array $parameters, array $options): string {
      $this->urlOptions[$parameters['report_id']] = $options;

      return 'http://example.com/admin/reports/integrations/' . $parameters['report_id'];
    });

    $container = new ContainerBuilder();
    $container->set('logger.factory', $logger_factory);
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);
  }

  /**
   * Test that jsCallback posts the report result to the parent window.
   */
  public function testJsCallbackSuccess(): void {
    $report = $this->createReport('report_a', ['callback' => ['success' => TRUE, 'messages' => ['First', 'Second']]]);
    $manager = $this->createManager([], ['report_a' => $report]);

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->expects($this->once())
      ->method('renderInIsolation')
      ->with($this->callback(fn(array $element): bool => $element['#theme'] === 'item_list' && $element['#items'] === ['First', 'Second']))
      ->willReturn(Markup::create('<ul><li>First</li><li>Second</li></ul>'));

    $controller = new IntegrationReportController($manager, $renderer);
    $response = $controller->jsCallback('report_a');

    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    $this->assertSame('no-cache', $response->headers->get('Pragma'));
    $this->assertSame('-1', $response->headers->get('Expires'));

    $payload = $this->extractPayload((string) $response->getContent());
    $this->assertSame(['type', 'id', 'success', 'message', 'time'], array_keys($payload));
    $this->assertSame('IntegrationReportHandler', $payload['type']);
    $this->assertSame('report_a', $payload['id']);
    $this->assertTrue($payload['success']);
    $this->assertSame('<ul><li>First</li><li>Second</li></ul>', $payload['message']);
    $this->assertIsInt($payload['time']);
    $this->assertGreaterThanOrEqual(0, $payload['time']);
  }

  /**
   * Test how jsCallback normalizes the callback() result.
   *
   * @param array<string, mixed> $result
   *   The callback() result.
   * @param bool $expected_success
   *   The expected posted success.
   * @param string $expected_message
   *   The expected posted message.
   *
   * @dataProvider dataProviderJsCallbackNormalizesResult
   */
  #[DataProvider('dataProviderJsCallbackNormalizesResult')]
  public function testJsCallbackNormalizesResult(array $result, bool $expected_success, string $expected_message): void {
    $report = $this->createReport('report_a', ['callback' => $result]);
    $manager = $this->createManager([], ['report_a' => $report]);

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('renderInIsolation')->willReturn(Markup::create('<ul><li>rendered</li></ul>'));

    $controller = new IntegrationReportController($manager, $renderer);
    $payload = $this->extractPayload((string) $controller->jsCallback('report_a')->getContent());

    $this->assertSame(['type', 'id', 'success', 'message', 'time'], array_keys($payload), 'Extra result keys are not posted.');
    $this->assertSame($expected_success, $payload['success']);
    $this->assertSame($expected_message, $payload['message']);
  }

  /**
   * Data provider for testJsCallbackNormalizesResult().
   *
   * @return array<string, array<int, mixed>>
   *   The callback() result, the expected success and the expected message.
   */
  public static function dataProviderJsCallbackNormalizesResult(): array {
    return [
      'no messages key' => [['success' => TRUE], TRUE, ''],
      'empty messages' => [['success' => TRUE, 'messages' => []], TRUE, ''],
      'messages not an array' => [['success' => TRUE, 'messages' => 'text'], TRUE, ''],
      'no success key' => [['messages' => ['m']], FALSE, '<ul><li>rendered</li></ul>'],
      'truthy success' => [['success' => 1], TRUE, ''],
      'falsy success' => [['success' => 0], FALSE, ''],
      'extra keys' => [['success' => TRUE, 'class' => 'Other', 'type' => 'Forged'], TRUE, ''],
    ];
  }

  /**
   * Test that an exception in callback() is logged and posted as a failure.
   */
  public function testJsCallbackException(): void {
    $report = $this->createReport('report_a', ['exception' => new \RuntimeException('Token abc123 rejected')]);
    $manager = $this->createManager([], ['report_a' => $report]);

    $this->logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, $this->anything(), $this->callback(fn(array $variables): bool => $variables['@message'] === 'Token abc123 rejected'));

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('renderInIsolation')->willReturnCallback(fn(array $element): string => '<ul><li>' . implode('</li><li>', array_map(strval(...), $element['#items'])) . '</li></ul>');

    $controller = new IntegrationReportController($manager, $renderer);
    $response = $controller->jsCallback('report_a');
    $payload = $this->extractPayload((string) $response->getContent());

    $this->assertSame(200, $response->getStatusCode());
    $this->assertFalse($payload['success']);
    $this->assertStringContainsString('The check threw an exception.', $payload['message']);
    $this->assertStringNotContainsString('abc123', $payload['message']);
  }

  /**
   * Test that the posted JSON cannot close the callback page script.
   */
  public function testJsCallbackEncodesScriptBreakout(): void {
    $report = $this->createReport('report_a', ['callback' => ['success' => TRUE, 'messages' => ['x']]]);
    $manager = $this->createManager([], ['report_a' => $report]);

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('renderInIsolation')->willReturn(Markup::create('</script><script>window.xss=1</script>'));

    $controller = new IntegrationReportController($manager, $renderer);
    $content = (string) $controller->jsCallback('report_a')->getContent();

    $this->assertSame(1, substr_count($content, '</script>'));
    $this->assertSame('</script><script>window.xss=1</script>', $this->extractPayload($content)['message']);
  }

  /**
   * Test that jsCallback returns 400, escaped, and logs an unknown report ID.
   *
   * @dataProvider dataProviderJsCallbackUnknownReport
   */
  #[DataProvider('dataProviderJsCallbackUnknownReport')]
  public function testJsCallbackUnknownReport(string $report_id, string $expected, string $unexpected): void {
    $manager = $this->createManager([], []);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with('Unable to find report @id in JS callback.', ['@id' => $report_id]);

    $controller = new IntegrationReportController($manager, $this->createMock(RendererInterface::class));
    $response = $controller->jsCallback($report_id);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    $this->assertStringContainsString($expected, (string) $response->getContent());

    if ($unexpected !== '') {
      $this->assertStringNotContainsString($unexpected, (string) $response->getContent());
    }
  }

  /**
   * Data provider for testJsCallbackUnknownReport().
   *
   * @return array<string, array<int, string>>
   *   Report ID, fragment expected and raw fragment rejected.
   */
  public static function dataProviderJsCallbackUnknownReport(): array {
    return [
      'plain' => ['missing', 'missing', ''],
      'script tag' => ['<script>evil</script>', '&lt;script&gt;evil&lt;/script&gt;', '<script>'],
      'image handler' => ['<img src=x onerror=alert(1)>', '&lt;img src=x onerror=alert(1)&gt;', '<img'],
      'quotes' => ['"\'', '&quot;&#039;', '"\''],
    ];
  }

  /**
   * Test that jsCallback denies a report without access.
   */
  public function testJsCallbackAccessDenied(): void {
    $report = $this->createReport('report_a', ['access' => FALSE]);
    $report->expects($this->never())->method('callback');

    $controller = new IntegrationReportController($this->createManager([], ['report_a' => $report]), $this->createMock(RendererInterface::class));

    $this->expectException(AccessDeniedHttpException::class);
    $controller->jsCallback('report_a');
  }

  /**
   * Test that jsCallback returns 404 for a report without a callback.
   */
  public function testJsCallbackNotFoundWithoutCallback(): void {
    $report = $this->createReport('report_a', ['usesCallback' => FALSE]);
    $report->expects($this->never())->method('callback');

    $controller = new IntegrationReportController($this->createManager([], ['report_a' => $report]), $this->createMock(RendererInterface::class));

    $this->expectException(NotFoundHttpException::class);
    $controller->jsCallback('report_a');
  }

  /**
   * Test the static factory builds the controller from container services.
   */
  public function testCreate(): void {
    $manager = $this->createMock(IntegrationReportPluginManagerInterface::class);
    $manager->expects($this->once())->method('getReports')->willReturn([]);
    $renderer = $this->createMock(RendererInterface::class);

    $container = $this->createMock(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      ['plugin.manager.integration_report', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $manager],
      ['renderer', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $renderer],
    ]);

    $build = IntegrationReportController::create($container)->overview();

    $this->assertSame([], $build['table']['#rows'], 'The controller reads reports from the injected manager.');
  }

  /**
   * Test overview with no reports.
   */
  public function testOverviewEmpty(): void {
    $controller = new IntegrationReportController($this->createManager([], []), $this->createMock(RendererInterface::class));
    $build = $controller->overview();

    $this->assertSame('table', $build['table']['#theme']);
    $this->assertSame([], $build['table']['#rows']);
    $this->assertSame(['integration-report-table'], $build['table']['#attributes']['class']);
    $this->assertSame([], $build['reports']);
    $this->assertSame(['integration_report/integration_report'], $build['#attached']['library']);
  }

  /**
   * Test overview rows keep the manager order and skip denied reports.
   */
  public function testOverviewRows(): void {
    $first = $this->createReport('first', ['label' => 'First <em>name</em>', 'description' => 'First & description', 'usesCallback' => FALSE]);
    $denied = $this->createReport('denied', ['access' => FALSE]);
    $denied->expects($this->never())->method('build');
    $denied->expects($this->never())->method('getLibraries');
    $second = $this->createReport('second', ['usesCallback' => FALSE]);

    $controller = new IntegrationReportController($this->createManager(['first' => $first, 'denied' => $denied, 'second' => $second]), $this->createMock(RendererInterface::class));
    $build = $controller->overview();

    $rows = $build['table']['#rows'];
    $this->assertCount(2, $rows);
    $this->assertSame(['first', 'second'], array_column($rows, 'data-status-result'));
    $this->assertSame(['warning'], $rows[0]['class']);
    $this->assertSame('<strong>First &lt;em&gt;name&lt;/em&gt;</strong><br />First &amp; description', (string) $rows[0]['data'][1]['data']);
    $this->assertSame('Loading...', (string) $rows[0]['data'][2]['data']);
    $this->assertSame(['first', 'second'], array_keys($build['reports']));
  }

  /**
   * Test overview adds a debug iframe only for reports that use a callback.
   *
   * @dataProvider dataProviderOverviewDebugIframe
   */
  #[DataProvider('dataProviderOverviewDebugIframe')]
  public function testOverviewDebugIframe(bool $uses_callback, ?bool $secure): void {
    $report = $this->createReport('report_a', ['usesCallback' => $uses_callback, 'secure' => $secure, 'label' => 'A <b>report</b>']);

    $controller = new IntegrationReportController($this->createManager(['report_a' => $report]), $this->createMock(RendererInterface::class));
    $build = $controller->overview();

    if (!$uses_callback) {
      $this->assertArrayNotHasKey('debug', $build['reports']['report_a']);
      $this->assertArrayNotHasKey('report_a', $this->urlOptions);

      return;
    }

    $debug = $build['reports']['report_a']['debug'];
    $this->assertSame('div', $debug['#tag']);
    $this->assertSame(['integration-report-debug-result'], $debug['#attributes']['class']);
    $this->assertSame('report_a', $debug['#attributes']['data-debug-result']);
    $this->assertSame('Content debug for A &lt;b&gt;report&lt;/b&gt;', (string) $debug['title']['#value']);
    $this->assertSame('iframe', $debug['iframe']['#tag']);
    $this->assertSame('http://example.com/admin/reports/integrations/report_a', $debug['iframe']['#attributes']['src']);
    $this->assertTrue($this->urlOptions['report_a']['absolute']);
    $this->assertSame($secure, $this->urlOptions['report_a']['https']);
  }

  /**
   * Data provider for testOverviewDebugIframe().
   *
   * @return array<string, array<int, bool|null>>
   *   Whether the report uses a callback, and its secure callback setting.
   */
  public static function dataProviderOverviewDebugIframe(): array {
    return [
      'no callback' => [FALSE, NULL],
      'callback, page protocol' => [TRUE, NULL],
      'callback, https' => [TRUE, TRUE],
      'callback, http' => [TRUE, FALSE],
    ];
  }

  /**
   * Test overview places each report's build() output below the table.
   */
  public function testOverviewBuild(): void {
    $with_build = $this->createReport('with_build', ['usesCallback' => FALSE, 'build' => ['#markup' => '<p>Footer</p>']]);
    $without_build = $this->createReport('without_build', ['usesCallback' => FALSE]);

    $controller = new IntegrationReportController($this->createManager(['with_build' => $with_build, 'without_build' => $without_build]), $this->createMock(RendererInterface::class));
    $build = $controller->overview();

    $this->assertSame(['#markup' => '<p>Footer</p>'], $build['reports']['with_build']['content']);
    $this->assertSame([], $build['reports']['without_build']['content']);
  }

  /**
   * Test overview attaches the libraries of accessible reports once each.
   */
  public function testOverviewLibraries(): void {
    $first = $this->createReport('first', ['usesCallback' => FALSE, 'libraries' => ['my_module/first', 'my_module/shared']]);
    $second = $this->createReport('second', ['usesCallback' => FALSE, 'libraries' => ['my_module/shared']]);
    $denied = $this->createReport('denied', ['access' => FALSE, 'libraries' => ['my_module/denied']]);

    $controller = new IntegrationReportController($this->createManager(['first' => $first, 'second' => $second, 'denied' => $denied]), $this->createMock(RendererInterface::class));
    $build = $controller->overview();

    $this->assertSame(['integration_report/integration_report', 'my_module/first', 'my_module/shared'], $build['#attached']['library']);
  }

  /**
   * Creates a mock report.
   *
   * @param string $id
   *   The plugin ID.
   * @param array<string, mixed> $settings
   *   Overrides for 'label', 'description', 'access', 'usesCallback',
   *   'secure', 'libraries', 'build', 'callback' and 'exception'.
   *
   * @return \Drupal\integration_report\IntegrationReportInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The report.
   */
  protected function createReport(string $id, array $settings = []): IntegrationReportInterface&MockObject {
    $report = $this->createMock(IntegrationReportInterface::class);
    $report->method('getPluginId')->willReturn($id);
    $report->method('label')->willReturn($settings['label'] ?? $id);
    $report->method('getDescription')->willReturn($settings['description'] ?? '');
    $report->method('access')->willReturn($settings['access'] ?? TRUE);
    $report->method('usesCallback')->willReturn($settings['usesCallback'] ?? TRUE);
    $report->method('isSecureCallback')->willReturn($settings['secure'] ?? NULL);
    $report->method('getLibraries')->willReturn($settings['libraries'] ?? []);
    $report->method('build')->willReturn($settings['build'] ?? []);

    if (isset($settings['exception'])) {
      $report->method('callback')->willThrowException($settings['exception']);
    }
    else {
      $report->method('callback')->willReturn($settings['callback'] ?? ['success' => TRUE]);
    }

    return $report;
  }

  /**
   * Creates a mock report manager.
   *
   * @param array<string, \Drupal\integration_report\IntegrationReportInterface> $reports
   *   Reports that getReports() returns.
   * @param array<string, \Drupal\integration_report\IntegrationReportInterface>|null $lookup
   *   Reports that getReport() finds, or NULL to use $reports.
   *
   * @return \Drupal\integration_report\IntegrationReportPluginManagerInterface
   *   The manager.
   */
  protected function createManager(array $reports, ?array $lookup = NULL): IntegrationReportPluginManagerInterface {
    $lookup ??= $reports;

    $manager = $this->createMock(IntegrationReportPluginManagerInterface::class);
    $manager->method('getReports')->willReturn($reports);
    $manager->method('getReport')->willReturnCallback(fn(string $id): ?IntegrationReportInterface => $lookup[$id] ?? NULL);

    return $manager;
  }

  /**
   * Extracts the posted payload from the callback page.
   *
   * @param string $content
   *   The callback page HTML.
   *
   * @return array<string, mixed>
   *   The decoded payload.
   */
  protected function extractPayload(string $content): array {
    $this->assertSame(1, preg_match('/parent\.postMessage\((.*), window\.location\.origin\);<\/script>/s', $content, $matches));

    return Json::decode($matches[1]);
  }

}
