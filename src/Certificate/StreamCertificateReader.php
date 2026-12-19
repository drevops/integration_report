<?php

declare(strict_types=1);

namespace Drupal\integration_report\Certificate;

/**
 * Reads a certificate over a TLS connection with PHP streams.
 *
 * Verification is off, so an expired or self-signed certificate can still be
 * read. The reader reports the expiry date only; it doesn't vouch for the
 * certificate chain or the host name.
 */
class StreamCertificateReader implements CertificateReaderInterface {

  /**
   * Constructs a StreamCertificateReader.
   *
   * @param float $timeout
   *   Seconds that the connection and the handshake may take.
   */
  public function __construct(
    protected readonly float $timeout = 10.0,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function read(string $host, int $port): int {
    $context = stream_context_create([
      'ssl' => [
        'capture_peer_cert' => TRUE,
        'peer_name' => $host,
        'SNI_enabled' => TRUE,
        'verify_peer' => FALSE,
        'verify_peer_name' => FALSE,
      ],
    ]);

    $stream = @stream_socket_client(sprintf('ssl://%s:%d', $host, $port), $error_code, $error_message, $this->timeout, STREAM_CLIENT_CONNECT, $context);

    if ($stream === FALSE) {
      throw new CertificateReadException(sprintf('Could not connect to %s:%d: %s', $host, $port, $error_message));
    }

    $params = stream_context_get_params($stream);
    fclose($stream);

    $certificate = $params['options']['ssl']['peer_certificate'] ?? NULL;

    if (!$certificate instanceof \OpenSSLCertificate) {
      throw new CertificateReadException(sprintf('%s:%d presented no certificate.', $host, $port));
    }

    return $this->expiryOf($certificate);
  }

  /**
   * Returns when a certificate expires.
   *
   * @param \OpenSSLCertificate $certificate
   *   The certificate.
   *
   * @return int
   *   The Unix timestamp after which the certificate is no longer valid.
   *
   * @throws \Drupal\integration_report\Certificate\CertificateReadException
   *   When the certificate has no expiry date.
   */
  public function expiryOf(\OpenSSLCertificate $certificate): int {
    $data = openssl_x509_parse($certificate);
    $expiry = is_array($data) ? ($data['validTo_time_t'] ?? NULL) : NULL;

    if (!is_int($expiry)) {
      throw new CertificateReadException('The certificate has no expiry date.');
    }

    return $expiry;
  }

}
