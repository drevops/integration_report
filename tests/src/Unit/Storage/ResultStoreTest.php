<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Storage;

use Drupal\Core\KeyValueStore\KeyValueMemoryFactory;
use Drupal\Core\Render\Markup;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Storage\ResultStore;
use Drupal\integration_report\Storage\StoredResult;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the stored results and their store.
 *
 * @covers \Drupal\integration_report\Storage\StoredResult
 * @covers \Drupal\integration_report\Storage\ResultStore
 *
 * @group integration_report
 */
#[Group('integration_report')]
class ResultStoreTest extends UnitTestCase {

  /**
   * Test a stored result made from the result of a check.
   *
   * @param \Drupal\integration_report\Result\CheckResult $result
   *   The result of the check.
   * @param \Drupal\integration_report\Storage\StoredResult $expected
   *   The expected stored result.
   */
  #[DataProvider('dataProviderFromCheckResult')]
  public function testFromCheckResult(CheckResult $result, StoredResult $expected): void {
    $this->assertEquals($expected, StoredResult::fromCheckResult($result, 1000));
  }

  /**
   * Data provider for testFromCheckResult().
   *
   * @return array<string, array{\Drupal\integration_report\Result\CheckResult, \Drupal\integration_report\Storage\StoredResult}>
   *   The result of the check and the expected stored result.
   */
  public static function dataProviderFromCheckResult(): array {
    return [
      'pass' => [
        new CheckResult('api', [StepResult::pass('Fine.')->forStep('a', 'A', 30)], 100),
        new StoredResult(ResultStatus::Pass, 1000, 30),
      ],
      'slow' => [
        new CheckResult('api', [StepResult::pass()->forStep('a', 'A', 150)], 100),
        new StoredResult(ResultStatus::Slow, 1000, 150),
      ],
      'fail with a string message' => [
        new CheckResult('api', [StepResult::pass()->forStep('a', 'A', 5), StepResult::fail('1 < 2')->forStep('b', 'API answers', 7)], 100),
        new StoredResult(ResultStatus::Fail, 1000, 12, 'API answers', '1 < 2'),
      ],
      'fail with markup' => [
        new CheckResult('api', [StepResult::fail(Markup::create('<em>Denied</em> &amp; logged'))->forStep('b', 'Key accepted', 7)], 100),
        new StoredResult(ResultStatus::Fail, 1000, 7, 'Key accepted', 'Denied & logged'),
      ],
      'fail with a long message' => [
        new CheckResult('api', [StepResult::fail(str_repeat('a', 5000))->forStep('b', 'Key accepted', 7)], 100),
        new StoredResult(ResultStatus::Fail, 1000, 7, 'Key accepted', str_repeat('a', 999) . '…'),
      ],
      'fail without a message' => [
        new CheckResult('api', [StepResult::fail()->forStep('b', 'Key accepted', 7)], 100),
        new StoredResult(ResultStatus::Fail, 1000, 7, 'Key accepted'),
      ],
    ];
  }

  /**
   * Test that toArray() and fromArray() round trip.
   */
  public function testArrayRoundTrip(): void {
    $result = new StoredResult(ResultStatus::Fail, 1000, 12, 'API answers', 'Timed out.');

    $this->assertSame(['status' => 'fail', 'time' => 1000, 'duration' => 12, 'failed_step' => 'API answers', 'message' => 'Timed out.'], $result->toArray());
    $this->assertEquals($result, StoredResult::fromArray($result->toArray()));
  }

  /**
   * Test fromArray() with incomplete or invalid values.
   *
   * @param array<mixed> $values
   *   The values.
   * @param \Drupal\integration_report\Storage\StoredResult|null $expected
   *   The expected stored result.
   */
  #[DataProvider('dataProviderFromArray')]
  public function testFromArray(array $values, ?StoredResult $expected): void {
    $this->assertEquals($expected, StoredResult::fromArray($values));
  }

  /**
   * Data provider for testFromArray().
   *
   * @return array<string, array{array<mixed>, \Drupal\integration_report\Storage\StoredResult|null}>
   *   The values and the expected stored result.
   */
  public static function dataProviderFromArray(): array {
    return [
      'empty' => [[], NULL],
      'unknown status' => [['status' => 'broken', 'time' => 1000], NULL],
      'status not a string' => [['status' => 1, 'time' => 1000], NULL],
      'time missing' => [['status' => 'pass'], NULL],
      'time not an integer' => [['status' => 'pass', 'time' => '1000'], NULL],
      'only required values' => [['status' => 'pass', 'time' => 1000], new StoredResult(ResultStatus::Pass, 1000)],
      'invalid optional values' => [['status' => 'fail', 'time' => 1000, 'duration' => '5', 'failed_step' => ['a'], 'message' => 3], new StoredResult(ResultStatus::Fail, 1000)],
    ];
  }

  /**
   * Test that the store saves, reads and lists stored results.
   */
  public function testStore(): void {
    $factory = new KeyValueMemoryFactory();
    $store = new ResultStore($factory);

    $this->assertNull($store->get('stripe', 'api'));
    $this->assertSame([], $store->getAll());

    $api = new StoredResult(ResultStatus::Fail, 1000, 12, 'API answers', 'Timed out.');
    $login = new StoredResult(ResultStatus::Pass, 1000, 3);
    $store->set('stripe', 'api', $api);
    $store->set('sso', 'login', $login);

    $this->assertEquals($api, $store->get('stripe', 'api'));
    $this->assertNull($store->get('stripe', 'login'));
    $this->assertEquals(['sso/login' => $login, 'stripe/api' => $api], $store->getAll());
    $this->assertSame($api->toArray(), $factory->get(ResultStore::COLLECTION)->get('stripe/api'), 'The store holds plain arrays.');

    $store->set('stripe', 'api', $login);
    $this->assertEquals($login, $store->get('stripe', 'api'), 'A new result replaces the old one.');
  }

  /**
   * Test that the store skips values that are not stored results.
   */
  public function testStoreSkipsInvalidValues(): void {
    $factory = new KeyValueMemoryFactory();
    $collection = $factory->get(ResultStore::COLLECTION);
    $collection->set('stripe/api', 'not an array');
    $collection->set('stripe/webhooks', ['status' => 'broken']);
    $collection->set('sso/login', ['status' => 'pass', 'time' => 1000]);

    $store = new ResultStore($factory);

    $this->assertNull($store->get('stripe', 'api'));
    $this->assertNull($store->get('stripe', 'webhooks'));
    $this->assertSame(['sso/login'], array_keys($store->getAll()));
  }

}
