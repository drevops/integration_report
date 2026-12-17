<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Step;

use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report\Step\HttpStatusStep;
use Drupal\integration_report\Step\ResponseContainsStep;
use Drupal\integration_report\Step\StepContext;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests for the step classes and the step context.
 *
 * @covers \Drupal\integration_report\Step\StepBase
 * @covers \Drupal\integration_report\Step\CallbackStep
 * @covers \Drupal\integration_report\Step\HttpStepBase
 * @covers \Drupal\integration_report\Step\HttpStatusStep
 * @covers \Drupal\integration_report\Step\ResponseContainsStep
 * @covers \Drupal\integration_report\Step\StepContext
 *
 * @group integration_report
 */
#[Group('integration_report')]
class StepTest extends UnitTestCase {

  /**
   * Requests that the mock HTTP client sent.
   *
   * Guzzle's history middleware fills the array by reference.
   *
   * @var array<int, array{request: \Psr\Http\Message\RequestInterface, response: \Psr\Http\Message\ResponseInterface|null, error: mixed, options: array<mixed>}>|\ArrayAccess<int, array{request: \Psr\Http\Message\RequestInterface, response: \Psr\Http\Message\ResponseInterface|null, error: mixed, options: array<mixed>}>
   */
  protected array|\ArrayAccess $history = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Test that a CallbackStep runs its closure with the context.
   */
  public function testCallbackStep(): void {
    $context = new StepContext($this->createMock(ClientInterface::class));
    $result = StepResult::pass('Done.');

    $step = new CallbackStep('auth', 'Key accepted', function (StepContext $received) use ($context, $result): StepResult {
      $this->assertSame($context, $received);

      return $result;
    });

    $this->assertSame('auth', $step->id());
    $this->assertSame('Key accepted', $step->label());
    $this->assertSame($result, $step->run($context));
  }

  /**
   * Test that the context exposes the HTTP client and earlier results.
   */
  public function testStepContext(): void {
    $client = $this->createMock(ClientInterface::class);
    $context = new StepContext($client);
    $first = StepResult::pass(NULL, 'token-1')->forStep('token', 'Token', 1);
    $second = StepResult::fail()->forStep('verify', 'Verify', 1);

    $this->assertSame($client, $context->http());
    $this->assertNull($context->result('token'));
    $this->assertNull($context->value('token'));

    $with_first = $context->withResult($first);
    $with_both = $with_first->withResult($second);

    $this->assertNull($context->result('token'), 'withResult() leaves the original unchanged.');
    $this->assertSame($client, $with_both->http());
    $this->assertSame($first, $with_both->result('token'));
    $this->assertSame('token-1', $with_both->value('token'));
    $this->assertSame($second, $with_both->result('verify'));
    $this->assertNull($with_both->value('verify'));
    $this->assertNull($with_both->value('missing'));
  }

  /**
   * Test HttpStatusStep against the response status.
   */
  #[DataProvider('dataProviderHttpStatusStep')]
  public function testHttpStatusStep(int $status, int $expected_status, ResultStatus $expected, string $message): void {
    $response = new Response($status);
    $step = new HttpStatusStep('reachable', 'API answers', 'https://api.example.com/health', $expected_status, 'HEAD');

    $result = $step->run($this->createContext([$response]));

    $this->assertSame($expected, $result->status);
    $this->assertSame($message, (string) $result->message);
    $this->assertSame($expected === ResultStatus::Pass ? $response : NULL, $result->value);
    $this->assertSame('HEAD', $this->history[0]['request']->getMethod());
    $this->assertSame('https://api.example.com/health', (string) $this->history[0]['request']->getUri());
    $this->assertFalse($this->history[0]['options']['http_errors']);
  }

  /**
   * Data provider for testHttpStatusStep().
   *
   * @return array<string, array{int, int, \Drupal\integration_report\Result\ResultStatus, string}>
   *   The response status, the expected status, the result and its message.
   */
  public static function dataProviderHttpStatusStep(): array {
    return [
      'expected 200' => [200, 200, ResultStatus::Pass, 'https://api.example.com/health answered with HTTP 200.'],
      'expected 401' => [401, 401, ResultStatus::Pass, 'https://api.example.com/health answered with HTTP 401.'],
      'server error' => [500, 200, ResultStatus::Fail, 'https://api.example.com/health answered with HTTP 500 instead of 200.'],
      'redirect' => [302, 200, ResultStatus::Fail, 'https://api.example.com/health answered with HTTP 302 instead of 200.'],
    ];
  }

  /**
   * Test ResponseContainsStep against the response body.
   */
  #[DataProvider('dataProviderResponseContainsStep')]
  public function testResponseContainsStep(string $body, ResultStatus $expected, string $message): void {
    $step = new ResponseContainsStep('heading', 'Page shows its heading', 'https://example.com', 'Example Domain');

    $result = $step->run($this->createContext([new Response(200, [], $body)]));

    $this->assertSame($expected, $result->status);
    $this->assertSame($message, (string) $result->message);
    $this->assertSame($expected === ResultStatus::Pass ? $body : NULL, $result->value);
    $this->assertSame('GET', $this->history[0]['request']->getMethod());
  }

  /**
   * Data provider for testResponseContainsStep().
   *
   * @return array<string, array{string, \Drupal\integration_report\Result\ResultStatus, string}>
   *   The response body, the result and its message.
   */
  public static function dataProviderResponseContainsStep(): array {
    return [
      'contains' => ['<h1>Example Domain</h1>', ResultStatus::Pass, 'https://example.com answered with the expected text.'],
      'missing' => ['<h1>Other</h1>', ResultStatus::Fail, 'https://example.com answered without the expected text.'],
      'empty' => ['', ResultStatus::Fail, 'https://example.com answered without the expected text.'],
      'case differs' => ['example domain', ResultStatus::Fail, 'https://example.com answered without the expected text.'],
    ];
  }

  /**
   * Test that a connection failure fails the HTTP steps.
   */
  public function testHttpStepConnectionFailure(): void {
    $exception = new ConnectException('cURL error 6: Could not resolve host with token=secret', new Request('GET', 'https://api.example.com'));
    $step = new HttpStatusStep('reachable', 'API answers', 'https://api.example.com');

    $result = $step->run($this->createContext([$exception]));

    $this->assertSame(ResultStatus::Fail, $result->status);
    $this->assertSame('Could not connect to https://api.example.com.', (string) $result->message);
    $this->assertStringNotContainsString('secret', (string) $result->message);
  }

  /**
   * Test that other request errors reach the check runner.
   */
  public function testHttpStepOtherRequestError(): void {
    $exception = new RequestException('Too many redirects', new Request('GET', 'https://api.example.com'));
    $step = new ResponseContainsStep('heading', 'Heading', 'https://api.example.com', 'text');

    $this->expectExceptionObject($exception);
    $step->run($this->createContext([$exception]));
  }

  /**
   * Creates a context whose HTTP client returns the given responses.
   *
   * @param list<\Psr\Http\Message\ResponseInterface|\Throwable> $queue
   *   Responses or exceptions, in order.
   */
  protected function createContext(array $queue): StepContext {
    $stack = HandlerStack::create(new MockHandler($queue));
    $stack->push(Middleware::history($this->history));

    return new StepContext(new Client(['handler' => $stack]));
  }

}
