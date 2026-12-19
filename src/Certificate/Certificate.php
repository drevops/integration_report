<?php

declare(strict_types=1);

namespace Drupal\integration_report\Certificate;

/**
 * What a certificate reader learned about a host's certificate.
 */
final readonly class Certificate {

  /**
   * Constructs a Certificate.
   *
   * @param int $expiry
   *   The Unix timestamp after which the certificate is no longer valid.
   * @param bool $trusted
   *   Whether the certificate chains to a trusted root and matches the host
   *   name.
   */
  public function __construct(
    public int $expiry,
    public bool $trusted,
  ) {}

}
