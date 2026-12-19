<?php

declare(strict_types=1);

namespace Drupal\integration_report\Certificate;

/**
 * Reads the TLS certificate that a host presents.
 */
interface CertificateReaderInterface {

  /**
   * Returns when the certificate of a host expires.
   *
   * @param string $host
   *   The host name.
   * @param int $port
   *   The port.
   *
   * @return int
   *   The Unix timestamp after which the certificate is no longer valid.
   *
   * @throws \Drupal\integration_report\Certificate\CertificateReadException
   *   When the connection fails or the certificate can't be read.
   */
  public function read(string $host, int $port): int;

}
