<?php

declare(strict_types=1);

namespace Drupal\integration_report\Certificate;

/**
 * Reads the TLS certificate that a host presents.
 */
interface CertificateReaderInterface {

  /**
   * Returns the expiry and the trust of the certificate of a host.
   *
   * @param string $host
   *   The host name.
   * @param int $port
   *   The port.
   *
   * @return \Drupal\integration_report\Certificate\Certificate
   *   The certificate.
   *
   * @throws \Drupal\integration_report\Certificate\CertificateReadException
   *   When the connection fails or the certificate can't be read.
   */
  public function read(string $host, int $port): Certificate;

}
