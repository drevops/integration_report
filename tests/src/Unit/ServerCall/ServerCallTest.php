<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\ServerCall;

use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the server call request and response.
 *
 * @covers \Drupal\integration_report\ServerCall\ServerCallRequest
 * @covers \Drupal\integration_report\ServerCall\ServerCallResponse
 *
 * @group integration_report
 */
#[Group('integration_report')]
class ServerCallTest extends UnitTestCase {

  /**
   * Test the typed getters of a request.
   *
   * @param string $key
   *   The payload key.
   * @param string|null $string
   *   The expected getString() value.
   * @param int|null $int
   *   The expected getInt() value.
   * @param bool|null $bool
   *   The expected getBool() value.
   * @param bool $has
   *   The expected has() value.
   */
  #[DataProvider('dataProviderGetters')]
  public function testGetters(string $key, ?string $string, ?int $int, ?bool $bool, bool $has): void {
    $request = new ServerCallRequest('verify', [
      'token' => 'tok_1',
      'count' => 3,
      'valid' => TRUE,
      'nested' => ['a' => 1],
      'nothing' => NULL,
      'numeric' => '42',
    ]);

    $this->assertSame('verify', $request->name);
    $this->assertSame($string, $request->getString($key));
    $this->assertSame($int, $request->getInt($key));
    $this->assertSame($bool, $request->getBool($key));
    $this->assertSame($has, $request->has($key));
  }

  /**
   * Data provider for testGetters().
   *
   * @return array<string, array{string, string|null, int|null, bool|null, bool}>
   *   The key and the expected values of the getters.
   */
  public static function dataProviderGetters(): array {
    return [
      'string' => ['token', 'tok_1', NULL, NULL, TRUE],
      'integer' => ['count', NULL, 3, NULL, TRUE],
      'boolean' => ['valid', NULL, NULL, TRUE, TRUE],
      'array' => ['nested', NULL, NULL, NULL, TRUE],
      'null' => ['nothing', NULL, NULL, NULL, TRUE],
      'numeric string' => ['numeric', '42', NULL, NULL, TRUE],
      'missing' => ['missing', NULL, NULL, NULL, FALSE],
    ];
  }

  /**
   * Test the whole payload of a request.
   */
  public function testPayload(): void {
    $this->assertSame(['a' => ['b' => 1]], (new ServerCallRequest('verify', ['a' => ['b' => 1]]))->payload());
    $this->assertSame([], (new ServerCallRequest('verify'))->payload());
  }

  /**
   * Test that a response serializes to its values.
   */
  public function testResponse(): void {
    $this->assertSame(['valid' => TRUE, 'count' => 2], ServerCallResponse::create(['valid' => TRUE, 'count' => 2])->jsonSerialize());
    $this->assertSame([], ServerCallResponse::create()->jsonSerialize());
    $this->assertSame('{"valid":false}', json_encode(ServerCallResponse::create(['valid' => FALSE])));
  }

}
