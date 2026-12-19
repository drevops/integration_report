<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Builder;

use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Builder\CheckBuilder;
use Drupal\integration_report\Definition\BrowserDefinition;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Definition\RunOn;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests browser checks in CheckBuilder, and BrowserDefinition.
 *
 * @covers \Drupal\integration_report\Builder\CheckBuilder
 * @covers \Drupal\integration_report\Definition\BrowserDefinition
 * @covers \Drupal\integration_report\Definition\CheckDefinition
 *
 * @group integration_report
 */
#[Group('integration_report')]
class BrowserCheckBuilderTest extends UnitTestCase {

  /**
   * Test that a browser check keeps its script, page, data and server calls.
   */
  public function testBrowserCheck(): void {
    $data = new \ArrayObject(['key' => 'public']);
    $verify = static fn(ServerCallRequest $request): ServerCallResponse => ServerCallResponse::create(['valid' => $request->getString('token') === 'tok']);
    $refund = static fn(): ServerCallResponse => ServerCallResponse::create();

    $builder = new CheckBuilder('checkout', 'Checkout');
    $this->assertSame($builder, $builder->browser('https://cdn.example.com/check.js'));
    $this->assertSame($builder, $builder->page(BrowserPage::Anonymous));
    $this->assertSame($builder, $builder->data(new JsonData(['key' => 'public'])));
    $this->assertSame($builder, $builder->serverCall('verify', $verify)->serverCall('refund', $refund));

    $check = $builder->slowAfter(2000)->build();

    $this->assertTrue($check->isBrowser());
    $this->assertSame([], $check->steps);
    $this->assertSame(2000, $check->slowAfter);
    $this->assertNotNull($check->browser);
    $this->assertSame('https://cdn.example.com/check.js', $check->browser->script);
    $this->assertSame(BrowserPage::Anonymous, $check->browser->page);
    $this->assertSame($data->getArrayCopy(), $check->browser->data?->jsonSerialize());
    $this->assertSame(['verify', 'refund'], $check->browser->serverCallNames());

    $answer = $check->browser->handle(new ServerCallRequest('verify', ['token' => 'tok']));
    $this->assertNotNull($answer);
    $this->assertSame(['valid' => TRUE], $answer->jsonSerialize());
    $this->assertNull($check->browser->handle(new ServerCallRequest('unknown')), 'An unknown name has no handler.');
  }

  /**
   * Test the defaults of a browser check.
   */
  public function testBrowserCheckDefaults(): void {
    $check = (new CheckBuilder('widget', 'Widget'))->browser('/modules/custom/my_module/js/widget.js')->build();

    $this->assertNotNull($check->browser);
    $this->assertSame(BrowserPage::Minimal, $check->browser->page);
    $this->assertNull($check->browser->data);
    $this->assertSame([], $check->browser->serverCallNames());
    $this->assertSame(CheckDefinition::DEFAULT_SLOW_AFTER, $check->slowAfter);
    $this->assertSame(RunOn::Both, $check->runOn);
  }

  /**
   * Test that a browser check can run only on page load.
   */
  public function testBrowserCheckPageOnly(): void {
    $check = (new CheckBuilder('widget', 'Widget'))->runOn(RunOn::Page)->browser('/widget.js')->build();

    $this->assertTrue($check->isBrowser());
    $this->assertSame(RunOn::Page, $check->runOn);
  }

  /**
   * Test that a browser check can't run only on the schedule.
   */
  #[DataProvider('dataProviderBrowserCheckScheduleOnly')]
  public function testBrowserCheckScheduleOnly(bool $run_on_first): void {
    $builder = new CheckBuilder('widget', 'Widget');

    if ($run_on_first) {
      $builder->runOn(RunOn::Schedule)->browser('/widget.js');
    }
    else {
      $builder->browser('/widget.js')->runOn(RunOn::Schedule);
    }

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Check "widget" runs in the browser, so it can\'t run only on the schedule.');
    $builder->build();
  }

  /**
   * Data provider for testBrowserCheckScheduleOnly().
   *
   * @return array<string, array{bool}>
   *   Whether runOn() is called before browser().
   */
  public static function dataProviderBrowserCheckScheduleOnly(): array {
    return [
      'runOn() first' => [TRUE],
      'browser() first' => [FALSE],
    ];
  }

  /**
   * Test that a server check is not a browser check.
   */
  public function testServerCheck(): void {
    $check = (new CheckBuilder('api', 'API'))->step(new CallbackStep('reachable', 'Reachable', static fn(): StepResult => StepResult::pass()))->build();

    $this->assertFalse($check->isBrowser());
    $this->assertNull($check->browser);
  }

  /**
   * Test that the script URL is absolute or starts with '/'.
   */
  #[DataProvider('dataProviderInvalidScript')]
  public function testInvalidScript(string $script): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The browser script of check "checkout" must be an http or https URL or a path that starts with "/".');
    (new CheckBuilder('checkout', 'Checkout'))->browser($script);
  }

  /**
   * Data provider for testInvalidScript().
   *
   * @return array<string, array{string}>
   *   The script URL.
   */
  public static function dataProviderInvalidScript(): array {
    return [
      'relative path' => ['js/check.js'],
      'protocol-relative' => ['//cdn.example.com/check.js'],
      'javascript' => ['javascript:alert(1)'],
      'data' => ['data:text/javascript,alert(1)'],
      'empty' => [''],
    ];
  }

  /**
   * Test that server steps and a browser script don't mix.
   */
  public function testStepsAndBrowserDontMix(): void {
    $step = new CallbackStep('reachable', 'Reachable', static fn(): StepResult => StepResult::pass());

    try {
      (new CheckBuilder('api', 'API'))->step($step)->browser('/check.js');
      $this->fail('A check with server steps became a browser check.');
    }
    catch (\LogicException $exception) {
      $this->assertSame('Check "api" has server steps, so it can\'t run in the browser.', $exception->getMessage());
    }

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Check "checkout" runs in the browser, so its script reports its steps.');
    (new CheckBuilder('checkout', 'Checkout'))->browser('/check.js')->step($step);
  }

  /**
   * Test that the browser settings need browser() first.
   */
  #[DataProvider('dataProviderBrowserSettingsNeedBrowser')]
  public function testBrowserSettingsNeedBrowser(string $method, string $message): void {
    $builder = new CheckBuilder('api', 'API');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage($message);

    match ($method) {
      'page' => $builder->page(BrowserPage::Minimal),
      'data' => $builder->data(new JsonData([])),
      default => $builder->serverCall('verify', static fn(): ServerCallResponse => ServerCallResponse::create()),
    };
  }

  /**
   * Data provider for testBrowserSettingsNeedBrowser().
   *
   * @return array<string, array{string, string}>
   *   The builder method and the expected exception message.
   */
  public static function dataProviderBrowserSettingsNeedBrowser(): array {
    return [
      'page' => ['page', 'Call browser() on check "api" before page().'],
      'data' => ['data', 'Call browser() on check "api" before data().'],
      'server call' => ['serverCall', 'Call browser() on check "api" before serverCall().'],
    ];
  }

  /**
   * Test that a server call name that is invalid or used twice is rejected.
   */
  #[DataProvider('dataProviderInvalidServerCallName')]
  public function testInvalidServerCallName(string $name, string $message): void {
    $handler = static fn(): ServerCallResponse => ServerCallResponse::create();
    $builder = (new CheckBuilder('checkout', 'Checkout'))->browser('/check.js')->serverCall('verify', $handler);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);
    $builder->serverCall($name, $handler);
  }

  /**
   * Data provider for testInvalidServerCallName().
   *
   * @return array<string, array{string, string}>
   *   The name and the expected exception message.
   */
  public static function dataProviderInvalidServerCallName(): array {
    return [
      'duplicate' => ['verify', 'Check "checkout" already has a server call named "verify".'],
      'uppercase' => ['Verify', 'The server call ID "Verify" must contain only lowercase letters, digits and underscores.'],
      'slash' => ['a/b', 'The server call ID "a/b" must contain only lowercase letters, digits and underscores.'],
    ];
  }

  /**
   * Test that a check without steps or a script can't be built.
   */
  public function testEmptyCheck(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Check "api" has no steps.');
    (new CheckBuilder('api', 'API'))->build();
  }

  /**
   * Test that a numeric server call name stays a string that can be handled.
   */
  public function testNumericServerCallName(): void {
    $check = (new CheckBuilder('checkout', 'Checkout'))
      ->browser('/check.js')
      ->serverCall('123', static fn(): ServerCallResponse => ServerCallResponse::create(['ok' => TRUE]))
      ->serverCall('verify', static fn(): ServerCallResponse => ServerCallResponse::create())
      ->build();

    $this->assertNotNull($check->browser);
    $this->assertSame(['123', 'verify'], $check->browser->serverCallNames());
    $this->assertSame(['ok' => TRUE], $check->browser->handle(new ServerCallRequest('123'))?->jsonSerialize());
  }

  /**
   * Test that a BrowserDefinition constructed directly behaves the same.
   */
  public function testBrowserDefinition(): void {
    $definition = new BrowserDefinition('/check.js');

    $this->assertSame(BrowserPage::Minimal, $definition->page);
    $this->assertNull($definition->data);
    $this->assertSame([], $definition->serverCallNames());
    $this->assertNull($definition->handle(new ServerCallRequest('verify')));
  }

}

/**
 * Data that serializes to the given values.
 */
final readonly class JsonData implements \JsonSerializable {

  /**
   * Constructs JsonData.
   *
   * @param array<string, mixed> $values
   *   The values.
   */
  public function __construct(protected array $values) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The values.
   */
  public function jsonSerialize(): array {
    return $this->values;
  }

}
