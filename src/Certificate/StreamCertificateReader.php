<?php

declare(strict_types=1);

namespace Drupal\integration_report\Certificate;

/**
 * Reads a certificate over a TLS connection with PHP streams.
 *
 * The first handshake verifies the chain and the host name. When it fails, a
 * second handshake without verification reads the certificate, which is then
 * marked untrusted, so an expired certificate still reports its date.
 */
class StreamCertificateReader implements CertificateReaderInterface {

  /**
   * Constructs a StreamCertificateReader.
   *
   * @param float $timeout
   *   Seconds that each connection and its handshake may take.
   */
  public function __construct(
    protected readonly float $timeout = 10.0,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function read(string $host, int $port): Certificate {
    $certificate = $this->connect($host, $port, TRUE);

    if ($certificate instanceof \OpenSSLCertificate) {
      return new Certificate($this->expiryOf($certificate), TRUE);
    }

    $certificate = $this->connect($host, $port, FALSE);

    if (!$certificate instanceof \OpenSSLCertificate) {
      throw new CertificateReadException(sprintf('Could not read the certificate of %s:%d.', $host, $port));
    }

    return new Certificate($this->expiryOf($certificate), FALSE);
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

  /**
   * Connects to a host and returns the certificate it presents.
   *
   * @param string $host
   *   The host name.
   * @param int $port
   *   The port.
   * @param bool $verify
   *   Whether the handshake verifies the chain and the host name.
   *
   * @return \OpenSSLCertificate|null
   *   The certificate, or NULL when the connection or the handshake fails.
   */
  protected function connect(string $host, int $port, bool $verify): ?\OpenSSLCertificate {
    $context = stream_context_create([
      'ssl' => [
        'capture_peer_cert' => TRUE,
        'peer_name' => $host,
        'SNI_enabled' => TRUE,
        'verify_peer' => $verify,
        'verify_peer_name' => $verify,
      ],
    ]);

    $stream = @stream_socket_client($this->address($host, $port), $error_code, $error_message, $this->timeout, STREAM_CLIENT_CONNECT, $context);

    if ($stream === FALSE) {
      return NULL;
    }

    $params = stream_context_get_params($stream);
    fclose($stream);

    $certificate = $params['options']['ssl']['peer_certificate'] ?? NULL;

    return $certificate instanceof \OpenSSLCertificate ? $certificate : NULL;
  }

  /**
   * Returns the socket address of a host and port.
   *
   * @param string $host
   *   The host name, IPv4 address or IPv6 address.
   * @param int $port
   *   The port.
   *
   * @return string
   *   The address, with an IPv6 address in brackets.
   */
  protected function address(string $host, int $port): string {
    $is_ipv6 = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== FALSE;

    return sprintf($is_ipv6 ? 'ssl://[%s]:%d' : 'ssl://%s:%d', $host, $port);
  }

}
