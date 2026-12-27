<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\CsrfRequestHeaderAccessCheck;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\FormattedDateDiff;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Controller\IntegrationReportController;
use Drupal\integration_report\Definition\BrowserDefinition;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Definition\RunOn;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Runner\CheckRunnerInterface;
use Drupal\integration_report\ServerCall\ServerCallHandlerInterface;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\integration_report\Storage\ResultStoreInterface;
use Drupal\integration_report\Storage\StoredResult;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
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
   * Options that the URL generator received, keyed by 'integration/check'.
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
      $key = $parameters['integration'] . '/' . $parameters['check'];
      $this->urlOptions[$key] = $options;

      return 'http://example.com/admin/reports/integrations/' . $key . ($route === 'integration_report.browser' ? '/browser' : '');
    });

    $container = new ContainerBuilder();
    $container->set('logger.factory', $logger_factory);
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);
    Html::resetSeenIds();
  }

  /**
   * Test that runCheck posts the check result to the parent window.
   */
  public function testRunCheckPostsResult(): void {
    $check = $this->createCheck('api');
    $integration = $this->createIntegration('stripe', ['checks' => [$check]]);
    $result = new CheckResult('api', [
      StepResult::pass('Reached.')->forStep('reachable', 'API answers', 40),
      StepResult::pass()->forStep('auth', 'Key accepted', 2),
    ], CheckDefinition::DEFAULT_SLOW_AFTER);

    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($this->once())->method('run')->with($check)->willReturn($result);

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->expects($this->once())->method('renderInIsolation')->willReturnCallback(function (array $element): string {
      $this->assertSame('item_list', $element['#theme']);
      $this->assertCount(2, $element['#items']);

      return '<ul><li>rendered</li></ul>';
    });

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $renderer, $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
    $response = $controller->runCheck('stripe', 'api', Request::create('/'));
    $content = (string) $response->getContent();

    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    $this->assertSame('no-cache', $response->headers->get('Pragma'));
    $this->assertSame('-1', $response->headers->get('Expires'));
    $this->assertStringContainsString(', window.location.origin);', $content);

    $payload = $this->extractPayload($content);
    $this->assertSame(['type', 'id', 'status', 'message', 'time'], array_keys($payload));
    $this->assertSame(IntegrationReportController::MESSAGE_TYPE, $payload['type']);
    $this->assertSame('stripe/api', $payload['id']);
    $this->assertSame('pass', $payload['status']);
    $this->assertSame('<ul><li>rendered</li></ul>', $payload['message']);
    $this->assertSame(42, $payload['time']);
  }

  /**
   * Test that runCheck posts the status of the check result.
   *
   * @param list<\Drupal\integration_report\Result\StepResult> $step_results
   *   The step results.
   * @param int $slow_after
   *   The slow threshold of the check.
   * @param string $expected
   *   The posted status.
   */
  #[DataProvider('dataProviderRunCheckStatus')]
  public function testRunCheckStatus(array $step_results, int $slow_after, string $expected): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->method('run')->willReturn(new CheckResult('api', $step_results, $slow_after));

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
    $payload = $this->extractPayload((string) $controller->runCheck('stripe', 'api', Request::create('/'))->getContent());

    $this->assertSame($expected, $payload['status']);
  }

  /**
   * Data provider for testRunCheckStatus().
   *
   * @return array<string, array{list<\Drupal\integration_report\Result\StepResult>, int, string}>
   *   Step results, the slow threshold and the expected status.
   */
  public static function dataProviderRunCheckStatus(): array {
    return [
      'all pass' => [[StepResult::pass()->forStep('a', 'A', 10)], 100, 'pass'],
      'pass but slow' => [[StepResult::pass()->forStep('a', 'A', 100)], 100, 'slow'],
      'failed step' => [[StepResult::fail()->forStep('a', 'A', 1), StepResult::skipped()->forStep('b', 'B', 0)], 100, 'fail'],
      'slow failure' => [[StepResult::fail()->forStep('a', 'A', 500)], 100, 'fail'],
    ];
  }

  /**
   * Test that each step result renders as 1 escaped list item.
   *
   * @param \Drupal\integration_report\Result\StepResult $result
   *   The step result.
   * @param string $expected
   *   The expected item markup.
   * @param string $class
   *   The expected status class of the item.
   */
  #[DataProvider('dataProviderRunCheckStepItems')]
  public function testRunCheckStepItems(StepResult $result, string $expected, string $class): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->method('run')->willReturn(new CheckResult('api', [$result], CheckDefinition::DEFAULT_SLOW_AFTER));

    $items = [];
    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('renderInIsolation')->willReturnCallback(function (array $element) use (&$items): string {
      $items = $element['#items'];

      return '';
    });

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $renderer, $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
    $controller->runCheck('stripe', 'api', Request::create('/'));

    $this->assertCount(1, $items);
    $this->assertSame($expected, (string) $items[0]['#markup']);
    $this->assertSame(['integration-report-step', $class], $items[0]['#wrapper_attributes']['class']);
  }

  /**
   * Data provider for testRunCheckStepItems().
   *
   * @return array<string, array{\Drupal\integration_report\Result\StepResult, string, string}>
   *   The step result, the expected item markup and the expected class.
   */
  public static function dataProviderRunCheckStepItems(): array {
    $line = '<span class="integration-report-step-status">%s</span> <span class="integration-report-step-label">%s</span> <span class="integration-report-step-time">(%d ms)</span>';
    $message = '<div class="integration-report-step-message">%s</div>';

    return [
      'pass without message' => [StepResult::pass()->forStep('a', 'API answers', 12), sprintf($line, 'Passed', 'API answers', 12), 'integration-report-step-pass'],
      'pass with empty message' => [StepResult::pass('')->forStep('a', 'API answers', 12), sprintf($line, 'Passed', 'API answers', 12), 'integration-report-step-pass'],
      'fail with plain message' => [StepResult::fail('Got <b>500</b> & more')->forStep('a', 'API answers', 3), sprintf($line, 'Failed', 'API answers', 3) . sprintf($message, 'Got &lt;b&gt;500&lt;/b&gt; &amp; more'), 'integration-report-step-fail'],
      'markup message' => [StepResult::pass(Markup::create('<em>fine</em>'))->forStep('a', 'API answers', 1), sprintf($line, 'Passed', 'API answers', 1) . sprintf($message, '<em>fine</em>'), 'integration-report-step-pass'],
      'skipped' => [StepResult::skipped('Not run.')->forStep('b', 'Key <accepted>', 0), sprintf($line, 'Skipped', 'Key &lt;accepted&gt;', 0) . sprintf($message, 'Not run.'), 'integration-report-step-skipped'],
    ];
  }

  /**
   * Test that the posted payload can't close the script element.
   */
  public function testRunCheckEncodesScriptBreakout(): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->method('run')->willReturn(new CheckResult('api', [StepResult::pass()->forStep('a', 'A', 1)], CheckDefinition::DEFAULT_SLOW_AFTER));

    $renderer = $this->createMock(RendererInterface::class);
    $renderer->method('renderInIsolation')->willReturn(Markup::create('</script><script>window.xss=1</script>'));

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $renderer, $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
    $content = (string) $controller->runCheck('stripe', 'api', Request::create('/'))->getContent();

    $this->assertSame(1, substr_count($content, '</script>'));
    $this->assertSame('</script><script>window.xss=1</script>', $this->extractPayload($content)['message']);
  }

  /**
   * Test that runCheck returns 400, escaped, and logs an unknown integration.
   */
  #[DataProvider('dataProviderRunCheckUnknownIntegration')]
  public function testRunCheckUnknownIntegration(string $integration_id, string $expected, string $unexpected): void {
    $this->logger->expects($this->once())
      ->method('warning')
      ->with('Unable to find integration @id for a check.', ['@id' => $integration_id]);

    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($this->never())->method('run');

    $controller = new IntegrationReportController($this->createManager([]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
    $response = $controller->runCheck($integration_id, 'api', Request::create('/'));

    $this->assertSame(400, $response->getStatusCode());
    $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    $this->assertStringContainsString($expected, (string) $response->getContent());

    if ($unexpected !== '') {
      $this->assertStringNotContainsString($unexpected, (string) $response->getContent());
    }
  }

  /**
   * Data provider for testRunCheckUnknownIntegration().
   *
   * @return array<string, array<int, string>>
   *   Integration ID, fragment expected and raw fragment rejected.
   */
  public static function dataProviderRunCheckUnknownIntegration(): array {
    return [
      'plain' => ['missing', 'missing', ''],
      'script tag' => ['<script>evil</script>', '&lt;script&gt;evil&lt;/script&gt;', '<script>'],
      'image handler' => ['<img src=x onerror=alert(1)>', '&lt;img src=x onerror=alert(1)&gt;', '<img'],
      'quotes' => ['"\'', '&quot;&#039;', '"\''],
    ];
  }

  /**
   * Test that runCheck denies an integration or a check without access.
   */
  #[DataProvider('dataProviderRunCheckAccessDenied')]
  public function testRunCheckAccessDenied(bool $integration_access, bool $check_access): void {
    $integration = $this->createIntegration('stripe', ['access' => $integration_access, 'checks' => [$this->createCheck('api', $check_access)]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($this->never())->method('run');

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());

    $this->expectException(AccessDeniedHttpException::class);
    $controller->runCheck('stripe', 'api', Request::create('/'));
  }

  /**
   * Data provider for testRunCheckAccessDenied().
   *
   * @return array<string, array{bool, bool}>
   *   The integration access and the check access.
   */
  public static function dataProviderRunCheckAccessDenied(): array {
    return [
      'integration denied' => [FALSE, TRUE],
      'check denied' => [TRUE, FALSE],
      'both denied' => [FALSE, FALSE],
    ];
  }

  /**
   * Test that runCheck runs nothing when a page of another site opens it.
   *
   * @param array<string, string> $headers
   *   The Fetch Metadata headers of the request.
   * @param bool $allowed
   *   Whether the check runs.
   */
  #[DataProvider('dataProviderRunCheckCrossSite')]
  public function testRunCheckCrossSite(array $headers, bool $allowed): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($allowed ? $this->once() : $this->never())->method('run')->willReturn(new CheckResult('api', [], CheckDefinition::DEFAULT_SLOW_AFTER));
    $request = Request::create('/');
    $request->headers->add($headers);

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());

    if (!$allowed) {
      $this->expectException(AccessDeniedHttpException::class);
    }

    $this->assertSame(200, $controller->runCheck('stripe', 'api', $request)->getStatusCode());
  }

  /**
   * Data provider for testRunCheckCrossSite().
   *
   * @return array<string, array{array<string, string>, bool}>
   *   The headers and whether the check runs.
   */
  public static function dataProviderRunCheckCrossSite(): array {
    return [
      'no headers' => [[], TRUE],
      'frame of the report page' => [['Sec-Fetch-Site' => 'same-origin', 'Sec-Fetch-Dest' => 'iframe'], TRUE],
      'opened from the address bar' => [['Sec-Fetch-Site' => 'none', 'Sec-Fetch-Dest' => 'document'], TRUE],
      'frame returns from single sign-on' => [['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'iframe'], TRUE],
      'window of another site' => [['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'document'], FALSE],
      'window of another subdomain' => [['Sec-Fetch-Site' => 'same-site', 'Sec-Fetch-Dest' => 'document'], FALSE],
      'image of another site' => [['Sec-Fetch-Site' => 'cross-site', 'Sec-Fetch-Dest' => 'image'], FALSE],
      'no destination' => [['Sec-Fetch-Site' => 'cross-site'], FALSE],
    ];
  }

  /**
   * Test that runCheck returns 404 for an unknown check.
   */
  public function testRunCheckUnknownCheck(): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($this->never())->method('run');

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());

    $this->expectException(NotFoundHttpException::class);
    $controller->runCheck('stripe', 'missing', Request::create('/'));
  }

  /**
   * Test the factory autowires the controller from container services.
   */
  public function testCreate(): void {
    $manager = $this->createMock(IntegrationPluginManagerInterface::class);
    $manager->expects($this->once())->method('getIntegrations')->willReturn([]);

    $container = \Drupal::getContainer();
    $this->assertInstanceOf(ContainerBuilder::class, $container);
    $container->set(IntegrationPluginManagerInterface::class, $manager);
    $container->set(CheckRunnerInterface::class, $this->createMock(CheckRunnerInterface::class));
    $container->set(RendererInterface::class, $this->createMock(RendererInterface::class));
    $container->set(CsrfTokenGenerator::class, $this->createCsrfToken());
    $container->set(ResultStoreInterface::class, $this->createResultStore());
    $container->set(DateFormatterInterface::class, $this->createDateFormatter());

    $build = IntegrationReportController::create($container)->overview();

    $this->assertArrayHasKey('empty', $build['integrations'], 'The controller reads integrations from the injected manager.');
  }

  /**
   * Test overview with no integrations.
   */
  public function testOverviewEmpty(): void {
    $build = $this->createController($this->createManager([]))->overview();

    $this->assertSame('container', $build['integrations']['#type']);
    $this->assertSame(['integration-report'], $build['integrations']['#attributes']['class']);
    $this->assertSame(['empty'], Element::children($build['integrations']));
    $this->assertSame('No integrations found.', (string) $build['integrations']['empty']['#value']);
    $this->assertSame(['integration_report/integration_report'], $build['#attached']['library']);
    $this->assertArrayNotHasKey('drupalSettings', $build['#attached'], 'A page without browser checks gets no CSRF token.');
    $this->assertSame(0, $build['#cache']['max-age']);
  }

  /**
   * Test overview groups keep the manager order and skip denied items.
   */
  public function testOverviewGroups(): void {
    $first = $this->createIntegration('first', [
      'label' => 'First <em>name</em>',
      'description' => 'First & description',
      'checks' => [
        new CheckDefinition('api', 'API <b>check</b>', 'API & description', []),
        $this->createCheck('denied_check', FALSE),
        $this->createCheck('webhooks'),
      ],
    ]);
    $denied = $this->createIntegration('denied', ['access' => FALSE, 'checks' => [$this->createCheck('api')]]);
    $denied->expects($this->never())->method('getChecks');
    $denied->expects($this->never())->method('build');
    $second = $this->createIntegration('second', ['checks' => [$this->createCheck('api')]]);

    $build = $this->createController($this->createManager(['first' => $first, 'denied' => $denied, 'second' => $second]))->overview();
    $groups = $build['integrations'];

    $this->assertSame(['first', 'second'], Element::children($groups));

    $group = $groups['first'];
    $this->assertSame('integration_report_integration', $group['#theme']);
    $this->assertSame('first', $group['#integration_id']);
    $this->assertSame('First <em>name</em>', $group['#label'], 'Twig escapes the label.');
    $this->assertSame('First & description', $group['#summary']);
    $this->assertSame('integration-report-first-checks', $group['#region_id']);
    $this->assertSame('pending', $group['#status']);
    $this->assertFalse($group['#expanded']);
    $this->assertNull($group['#message']);
    $this->assertSame(['api', 'webhooks'], array_keys($group['#checks']));

    $check = $group['#checks']['api'];
    $this->assertSame('integration_report_check', $check['#theme']);
    $this->assertSame('first/api', $check['#check_key']);
    $this->assertSame('API <b>check</b>', $check['#label']);
    $this->assertSame('API & description', $check['#summary']);
    $this->assertSame('integration-report-first-api-steps', $check['#region_id']);
    $this->assertNull($check['#last_run']);
    $this->assertSame('', $check['#last_run_status']);

    $this->assertSame('first/webhooks', $group['#checks']['webhooks']['#check_key']);
    $this->assertSame(['api'], array_keys($groups['second']['#checks']));
    $this->assertNotSame($group['#region_id'], $groups['second']['#region_id'], 'Each region has its own ID.');
  }

  /**
   * Test an integration whose checks all lack access.
   */
  public function testOverviewIntegrationWithoutChecks(): void {
    $integration = $this->createIntegration('hidden', ['checks' => [$this->createCheck('api', FALSE)]]);

    $group = $this->createController($this->createManager(['hidden' => $integration]))->overview()['integrations']['hidden'];

    $this->assertSame('none', $group['#status']);
    $this->assertSame([], $group['#checks']);
  }

  /**
   * Test that a check shows the result of its last scheduled run.
   *
   * @param \Drupal\integration_report\Storage\StoredResult $result
   *   The stored result.
   * @param string $expected
   *   The expected line.
   * @param bool $as_object
   *   Whether the date formatter returns a FormattedDateDiff object.
   */
  #[DataProvider('dataProviderOverviewLastRun')]
  public function testOverviewLastRun(StoredResult $result, string $expected, bool $as_object = FALSE): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api'), $this->createCheck('webhooks')]]);
    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $this->createMock(CheckRunnerInterface::class), $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(['stripe/api' => $result]), $this->createDateFormatter($as_object));

    $checks = $controller->overview()['integrations']['stripe']['#checks'];

    $this->assertSame($expected, (string) $checks['api']['#last_run']);
    $this->assertSame($result->status->value, $checks['api']['#last_run_status']);
    $this->assertNull($checks['webhooks']['#last_run'], 'A check without a stored result shows no line.');
  }

  /**
   * Data provider for testOverviewLastRun().
   *
   * @return array<string, array{0: \Drupal\integration_report\Storage\StoredResult, 1: string, 2?: bool}>
   *   The stored result, the expected line and whether the date formatter
   *   returns an object.
   */
  public static function dataProviderOverviewLastRun(): array {
    return [
      'pass' => [new StoredResult(ResultStatus::Pass, 1000, 40), 'Last scheduled run: OK, 15 minutes ago.'],
      'time as an object' => [new StoredResult(ResultStatus::Pass, 1000, 40), 'Last scheduled run: OK, 15 minutes ago.', TRUE],
      'slow' => [new StoredResult(ResultStatus::Slow, 1000, 40), 'Last scheduled run: SLOW, 15 minutes ago.'],
      'not run' => [new StoredResult(ResultStatus::Skipped, 1000), 'Last scheduled run: Not run, 15 minutes ago.'],
      'fail with message' => [new StoredResult(ResultStatus::Fail, 1000, 40, 'Token <b>check</b>', 'Rejected & logged.'), 'Last scheduled run: FAIL, 15 minutes ago. Token &lt;b&gt;check&lt;/b&gt;: Rejected &amp; logged.'],
      'fail without message' => [new StoredResult(ResultStatus::Fail, 1000, 40, 'Token check'), 'Last scheduled run: FAIL, 15 minutes ago. Token check failed.'],
    ];
  }

  /**
   * Test the row and the frame of a check in each run-on mode.
   *
   * @param \Drupal\integration_report\Definition\RunOn $run_on
   *   When the check runs.
   * @param \Drupal\integration_report\Storage\StoredResult|null $result
   *   The stored result of the check, or NULL for none.
   * @param string $status
   *   The expected starting status of the row.
   * @param string $status_text
   *   The expected text of the starting status.
   * @param string $src
   *   The expected frame attribute that holds the check URL.
   * @param bool $last_run
   *   Whether the row shows the last scheduled run.
   */
  #[DataProvider('dataProviderOverviewRunOn')]
  public function testOverviewRunOn(RunOn $run_on, ?StoredResult $result, string $status, string $status_text, string $src, bool $last_run): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createCheck('api', TRUE, $run_on)]]);
    $results = $result instanceof StoredResult ? ['stripe/api' => $result] : [];
    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $this->createMock(CheckRunnerInterface::class), $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore($results), $this->createDateFormatter());

    $check = $controller->overview()['integrations']['stripe']['#checks']['api'];

    $this->assertSame($status, $check['#status']);
    $this->assertSame($status_text, (string) $check['#status_text']);
    $this->assertSame($last_run, $check['#last_run'] !== NULL);

    $attributes = $check['#frame']['iframe']['#attributes'];
    $this->assertSame('http://example.com/admin/reports/integrations/stripe/api', $attributes[$src]);
    $this->assertArrayNotHasKey($src === 'src' ? 'data-src' : 'src', $attributes);
  }

  /**
   * Data provider for testOverviewRunOn().
   *
   * @return array<string, array{\Drupal\integration_report\Definition\RunOn, \Drupal\integration_report\Storage\StoredResult|null, string, string, string, bool}>
   *   The setting, the stored result, the expected status and its text, the
   *   frame attribute with the URL and whether the last run shows.
   */
  public static function dataProviderOverviewRunOn(): array {
    return [
      'both, no result' => [RunOn::Both, NULL, '', '', 'src', FALSE],
      'both, with result' => [RunOn::Both, new StoredResult(ResultStatus::Fail, 1000, 40), '', '', 'src', TRUE],
      'page, stale result hidden' => [RunOn::Page, new StoredResult(ResultStatus::Fail, 1000, 40), '', '', 'src', FALSE],
      'schedule, no result' => [RunOn::Schedule, NULL, 'skipped', 'Not run yet', 'data-src', FALSE],
      'schedule, pass' => [RunOn::Schedule, new StoredResult(ResultStatus::Pass, 1000, 40), 'pass', 'OK (40ms)', 'data-src', TRUE],
      'schedule, slow' => [RunOn::Schedule, new StoredResult(ResultStatus::Slow, 1000, 12000), 'slow', 'SLOW (12000ms)', 'data-src', TRUE],
      'schedule, fail' => [RunOn::Schedule, new StoredResult(ResultStatus::Fail, 1000, 7, 'Token check'), 'fail', 'FAIL (7ms)', 'data-src', TRUE],
      'schedule, stored as not run' => [RunOn::Schedule, new StoredResult(ResultStatus::Skipped, 1000), 'skipped', 'Not run yet', 'data-src', TRUE],
    ];
  }

  /**
   * Test overview adds a frame per check with the integration's protocol.
   */
  #[DataProvider('dataProviderOverviewCheckFrame')]
  public function testOverviewCheckFrame(?bool $https): void {
    $integration = $this->createIntegration('stripe', ['https' => $https, 'label' => 'A <b>name</b>', 'checks' => [new CheckDefinition('api', 'API <i>check</i>', '', [])]]);

    $build = $this->createController($this->createManager(['stripe' => $integration]))->overview();
    $frame = $build['integrations']['stripe']['#checks']['api']['#frame'];

    $this->assertSame('div', $frame['#tag']);
    $this->assertSame(['integration-report-debug-result'], $frame['#attributes']['class']);
    $this->assertSame('stripe/api', $frame['#attributes']['data-debug-result']);
    $this->assertSame('Content debug for A &lt;b&gt;name&lt;/b&gt;: API &lt;i&gt;check&lt;/i&gt;', (string) $frame['title']['#value']);
    $this->assertSame('iframe', $frame['iframe']['#tag']);
    $this->assertSame('http://example.com/admin/reports/integrations/stripe/api', $frame['iframe']['#attributes']['src']);
    $this->assertTrue($this->urlOptions['stripe/api']['absolute']);
    $this->assertSame($https, $this->urlOptions['stripe/api']['https']);
  }

  /**
   * Data provider for testOverviewCheckFrame().
   *
   * @return array<string, array{bool|null}>
   *   The HTTPS setting of the integration.
   */
  public static function dataProviderOverviewCheckFrame(): array {
    return [
      'page protocol' => [NULL],
      'https' => [TRUE],
      'http' => [FALSE],
    ];
  }

  /**
   * Test overview places each integration's build() output in its group.
   */
  public function testOverviewBuild(): void {
    $with_build = $this->createIntegration('with_build', ['build' => ['#markup' => '<p>Footer</p>']]);
    $without_build = $this->createIntegration('without_build');

    $build = $this->createController($this->createManager(['with_build' => $with_build, 'without_build' => $without_build]))->overview();

    $this->assertSame(['#markup' => '<p>Footer</p>'], $build['integrations']['with_build']['#content']);
    $this->assertSame([], $build['integrations']['without_build']['#content']);
  }

  /**
   * Test overview gives browser checks a sandboxed frame and their settings.
   */
  public function testOverviewBrowserChecks(): void {
    $listed = $this->createIntegration('listed', ['checks' => [$this->createBrowserCheck('checkout', ['verify', 'refund']), $this->createCheck('api')]]);
    $catch_all = $this->createIntegration('catch_all', ['catch_all' => TRUE, 'checks' => [$this->createBrowserCheck('widget')]]);
    $denied = $this->createIntegration('denied', ['access' => FALSE, 'checks' => [$this->createBrowserCheck('hidden')]]);

    $build = $this->createController($this->createManager(['listed' => $listed, 'catch_all' => $catch_all, 'denied' => $denied]))->overview();

    $frame = $build['integrations']['listed']['#checks']['checkout']['#frame']['iframe']['#attributes'];
    $this->assertSame('http://example.com/admin/reports/integrations/listed/checkout/browser', $frame['src']);
    $this->assertSame('allow-scripts', $frame['sandbox']);
    $this->assertSame('listed/checkout', $frame['data-browser-check']);

    $server_frame = $build['integrations']['listed']['#checks']['api']['#frame']['iframe']['#attributes'];
    $this->assertSame(['src' => 'http://example.com/admin/reports/integrations/listed/api'], $server_frame, 'A server check frame is not sandboxed.');

    $this->assertSame([
      'csrfToken' => 'token-1',
      'browserChecks' => [
        'listed/checkout' => ['serverCalls' => ['verify', 'refund'], 'anyServerCall' => FALSE, 'slowAfter' => 5000],
        'catch_all/widget' => ['serverCalls' => [], 'anyServerCall' => TRUE, 'slowAfter' => 5000],
      ],
    ], $build['#attached']['drupalSettings']['integrationReport']);
  }

  /**
   * Test that runCheck returns 404 for a browser check.
   */
  public function testRunCheckRejectsBrowserCheck(): void {
    $integration = $this->createIntegration('stripe', ['checks' => [$this->createBrowserCheck('checkout')]]);
    $runner = $this->createMock(CheckRunnerInterface::class);
    $runner->expects($this->never())->method('run');

    $controller = new IntegrationReportController($this->createManager(['stripe' => $integration]), $runner, $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());

    $this->expectException(NotFoundHttpException::class);
    $controller->runCheck('stripe', 'checkout', Request::create('/'));
  }

  /**
   * Test overview reports an integration whose checks can't be loaded.
   */
  public function testOverviewBrokenIntegration(): void {
    $broken = $this->createIntegration('broken', ['checks_exception' => new \LogicException('Check "api" has no steps.')]);
    $broken->expects($this->never())->method('build');
    $working = $this->createIntegration('working', ['checks' => [$this->createCheck('api')]]);

    $this->logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, $this->anything(), $this->callback(static fn(array $context): bool => $context['@message'] === 'Check "api" has no steps.'));

    $build = $this->createController($this->createManager(['broken' => $broken, 'working' => $working]))->overview();
    $broken_group = $build['integrations']['broken'];

    $this->assertSame(['broken', 'working'], Element::children($build['integrations']));
    $this->assertSame('fail', $broken_group['#status']);
    $this->assertTrue($broken_group['#expanded']);
    $this->assertSame('The checks of this integration could not be loaded. The site log has the details.', (string) $broken_group['#message']);
    $this->assertSame([], $broken_group['#checks']);
    $this->assertSame([], $broken_group['#content']);
    $this->assertSame('pending', $build['integrations']['working']['#status']);
    $this->assertSame(['api'], array_keys($build['integrations']['working']['#checks']));
  }

  /**
   * Creates a controller with a runner and a renderer that are not used.
   *
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $manager
   *   The integration plugin manager.
   */
  protected function createController(IntegrationPluginManagerInterface $manager): IntegrationReportController {
    return new IntegrationReportController($manager, $this->createMock(CheckRunnerInterface::class), $this->createMock(RendererInterface::class), $this->createCsrfToken(), $this->createResultStore(), $this->createDateFormatter());
  }

  /**
   * Creates a result store with the given stored results.
   *
   * @param array<string, \Drupal\integration_report\Storage\StoredResult> $results
   *   The results, keyed by 'integration/check'.
   */
  protected function createResultStore(array $results = []): ResultStoreInterface {
    $store = $this->createMock(ResultStoreInterface::class);
    $store->method('getAll')->willReturn($results);

    return $store;
  }

  /**
   * Creates a date formatter that formats every time as 15 minutes ago.
   *
   * @param bool $as_object
   *   Whether formatTimeDiffSince() returns a FormattedDateDiff object.
   */
  protected function createDateFormatter(bool $as_object = FALSE): DateFormatterInterface {
    $date_formatter = $this->createMock(DateFormatterInterface::class);
    $date_formatter->method('formatTimeDiffSince')->willReturn($as_object ? new FormattedDateDiff('15 minutes', 900) : '15 minutes');

    return $date_formatter;
  }

  /**
   * Creates a CSRF token generator that returns 'token-1' for server calls.
   */
  protected function createCsrfToken(): CsrfTokenGenerator {
    $csrf_token = $this->createMock(CsrfTokenGenerator::class);
    $csrf_token->method('get')->with(CsrfRequestHeaderAccessCheck::TOKEN_KEY)->willReturn('token-1');

    return $csrf_token;
  }

  /**
   * Creates a browser check.
   *
   * @param string $id
   *   The check ID.
   * @param list<string> $server_calls
   *   The names of its server calls.
   */
  protected function createBrowserCheck(string $id, array $server_calls = []): CheckDefinition {
    $handlers = array_fill_keys($server_calls, static fn(): ServerCallResponse => ServerCallResponse::create());

    return new CheckDefinition($id, $id, '', [], 5000, TRUE, new BrowserDefinition('/check.js', BrowserPage::Minimal, NULL, $handlers));
  }

  /**
   * Creates a check without steps.
   *
   * @param string $id
   *   The check ID.
   * @param bool $access
   *   The check access.
   * @param \Drupal\integration_report\Definition\RunOn $run_on
   *   When the check runs.
   */
  protected function createCheck(string $id, bool $access = TRUE, RunOn $run_on = RunOn::Both): CheckDefinition {
    return new CheckDefinition($id, $id, '', [], CheckDefinition::DEFAULT_SLOW_AFTER, $access, NULL, $run_on);
  }

  /**
   * Creates a mock integration.
   *
   * @param string $id
   *   The plugin ID.
   * @param array<string, mixed> $settings
   *   Overrides for 'label', 'description', 'access', 'https', 'catch_all',
   *   'build', 'checks' and 'checks_exception'.
   *
   * @return \Drupal\integration_report\IntegrationInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The integration.
   */
  protected function createIntegration(string $id, array $settings = []): IntegrationInterface&MockObject {
    $integration = empty($settings['catch_all']) ? $this->createMock(IntegrationInterface::class) : $this->createMockForIntersectionOfInterfaces([IntegrationInterface::class, ServerCallHandlerInterface::class]);
    $integration->method('getPluginId')->willReturn($id);
    $integration->method('label')->willReturn($settings['label'] ?? $id);
    $integration->method('getDescription')->willReturn($settings['description'] ?? '');
    $integration->method('access')->willReturn($settings['access'] ?? TRUE);
    $integration->method('usesHttps')->willReturn($settings['https'] ?? NULL);
    $integration->method('build')->willReturn($settings['build'] ?? []);

    if (isset($settings['checks_exception'])) {
      $integration->method('getChecks')->willThrowException($settings['checks_exception']);

      return $integration;
    }

    $checks = $settings['checks'] ?? [];
    $integration->method('getChecks')->willReturn($checks);
    $integration->method('getCheck')->willReturnCallback(static function (string $check_id) use ($checks): ?CheckDefinition {
      foreach ($checks as $check) {
        if ($check->id === $check_id) {
          return $check;
        }
      }

      return NULL;
    });

    return $integration;
  }

  /**
   * Creates a mock integration plugin manager.
   *
   * @param array<string, \Drupal\integration_report\IntegrationInterface> $integrations
   *   Integrations that getIntegrations() returns and getIntegration() finds.
   */
  protected function createManager(array $integrations): IntegrationPluginManagerInterface {
    $manager = $this->createMock(IntegrationPluginManagerInterface::class);
    $manager->method('getIntegrations')->willReturn($integrations);
    $manager->method('getIntegration')->willReturnCallback(static fn(string $id): ?IntegrationInterface => $integrations[$id] ?? NULL);

    return $manager;
  }

  /**
   * Extracts the posted payload from the check page.
   *
   * @param string $content
   *   The check page HTML.
   *
   * @return array<string, mixed>
   *   The decoded payload.
   */
  protected function extractPayload(string $content): array {
    $this->assertSame(1, preg_match('/parent\.postMessage\((.*), window\.location\.origin\);<\/script>/s', $content, $matches));

    return Json::decode($matches[1]);
  }

}
