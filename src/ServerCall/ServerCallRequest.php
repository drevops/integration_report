<?php

declare(strict_types=1);

namespace Drupal\integration_report\ServerCall;

/**
 * A server call that a browser step sent: its name and its payload.
 *
 * The payload comes from the script in the browser frame, so a handler
 * validates every value it reads.
 */
final readonly class ServerCallRequest {

  /**
   * Constructs a ServerCallRequest.
   *
   * @param string $name
   *   The name of the server call.
   * @param array<string, mixed> $payload
   *   The payload, decoded from JSON.
   */
  public function __construct(
    public string $name,
    protected array $payload = [],
  ) {}

  /**
   * Returns whether the payload has a key.
   */
  public function has(string $key): bool {
    return array_key_exists($key, $this->payload);
  }

  /**
   * Returns a string value of the payload.
   *
   * @param string $key
   *   The payload key.
   *
   * @return string|null
   *   The value, or NULL when the key is missing or the value isn't a string.
   */
  public function getString(string $key): ?string {
    $value = $this->payload[$key] ?? NULL;

    return is_string($value) ? $value : NULL;
  }

  /**
   * Returns an integer value of the payload.
   *
   * @param string $key
   *   The payload key.
   *
   * @return int|null
   *   The value, or NULL when the key is missing or the value isn't an integer.
   */
  public function getInt(string $key): ?int {
    $value = $this->payload[$key] ?? NULL;

    return is_int($value) ? $value : NULL;
  }

  /**
   * Returns a boolean value of the payload.
   *
   * @param string $key
   *   The payload key.
   *
   * @return bool|null
   *   The value, or NULL when the key is missing or the value isn't a boolean.
   */
  public function getBool(string $key): ?bool {
    $value = $this->payload[$key] ?? NULL;

    return is_bool($value) ? $value : NULL;
  }

  /**
   * Returns the whole payload, for a handler that reads nested values.
   *
   * @return array<string, mixed>
   *   The payload, decoded from JSON.
   */
  public function payload(): array {
    return $this->payload;
  }

}
