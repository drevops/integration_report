<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Certificate;

use Drupal\integration_report\Certificate\CertificateReadException;
use Drupal\integration_report\Certificate\StreamCertificateReader;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the stream certificate reader, without a network.
 *
 * @covers \Drupal\integration_report\Certificate\StreamCertificateReader
 *
 * @group integration_report
 */
#[Group('integration_report')]
class StreamCertificateReaderTest extends UnitTestCase {

  /**
   * Test that the expiry date comes from the certificate.
   */
  public function testExpiryOf(): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $this->assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);

    $csr = openssl_csr_new(['commonName' => 'api.example.com'], $key);
    $this->assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $csr);

    $certificate = openssl_csr_sign($csr, NULL, $key, 30);
    $this->assertInstanceOf(\OpenSSLCertificate::class, $certificate);

    $expiry = (new StreamCertificateReader())->expiryOf($certificate);

    $this->assertEqualsWithDelta(time() + 30 * 86400, $expiry, 60);
  }

  /**
   * Test that a refused connection throws a read exception.
   */
  public function testReadRefusedConnection(): void {
    $this->expectException(CertificateReadException::class);
    $this->expectExceptionMessage('Could not read the certificate of 127.0.0.1:1.');

    (new StreamCertificateReader(1.0))->read('127.0.0.1', 1);
  }

}
