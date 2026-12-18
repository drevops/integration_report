<?php

declare(strict_types=1);

namespace Drupal\integration_report_example;

/**
 * The values that the example browser check's script reads.
 *
 * @codeCoverageIgnore
 */
final readonly class ExampleBrowserData implements \JsonSerializable {

  /**
   * Constructs ExampleBrowserData.
   *
   * @param string $greeting
   *   The text that the script sends back in a server call.
   */
  public function __construct(
    public string $greeting,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array{greeting: string}
   *   The values for the script.
   */
  public function jsonSerialize(): array {
    return ['greeting' => $this->greeting];
  }

}
