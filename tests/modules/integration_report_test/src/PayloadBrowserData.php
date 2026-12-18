<?php

declare(strict_types=1);

namespace Drupal\integration_report_test;

/**
 * The values that the browser check of the payload integration reads.
 */
final readonly class PayloadBrowserData implements \JsonSerializable {

  /**
   * Constructs PayloadBrowserData.
   *
   * @param string $marker
   *   A value that the scripts read back.
   */
  public function __construct(
    public string $marker,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array{marker: string}
   *   The values for the script.
   */
  public function jsonSerialize(): array {
    return ['marker' => $this->marker];
  }

}
