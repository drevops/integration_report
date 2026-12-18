<?php

declare(strict_types=1);

namespace Drupal\integration_report\ServerCall;

/**
 * The answer of a server call, sent back to the script in the browser frame.
 *
 * Everything in the answer reaches the check's script, so it holds results
 * such as 'valid', never secrets.
 */
final readonly class ServerCallResponse implements \JsonSerializable {

  /**
   * Constructs a ServerCallResponse.
   *
   * @param array<string, scalar|array<mixed>|null> $values
   *   The values of the answer, keyed by name.
   */
  protected function __construct(
    protected array $values,
  ) {}

  /**
   * Creates an answer.
   *
   * @param array<string, scalar|array<mixed>|null> $values
   *   The values of the answer, keyed by name, such as ['valid' => TRUE].
   */
  public static function create(array $values = []): self {
    return new self($values);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, scalar|array<mixed>|null>
   *   The values of the answer.
   */
  public function jsonSerialize(): array {
    return $this->values;
  }

}
