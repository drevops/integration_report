<?php

declare(strict_types=1);

namespace Drupal\Tests\integration_report\Unit\Step;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\integration_report\Certificate\Certificate;
use Drupal\integration_report\Certificate\CertificateReaderInterface;
use Drupal\integration_report\Certificate\CertificateReadException;
use Drupal\integration_report\Result\ResultStatus;
use Drupal\integration_report\Step\CertificateExpiryStep;
use Drupal\integration_report\Step\StepContext;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests for the certificate-expiry step.
 *
 * @covers \Drupal\integration_report\Step\CertificateExpiryStep
 *
 * @group integration_report
 */
#[Group('integration_report')]
class CertificateExpiryStepTest extends UnitTestCase {

  /**
   * The current time of the tests: 2026-01-01 00:00:00 UTC.
   */
  protected const NOW = 1767225600;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Test the result of the step for a certificate's expiry.
   *
   * @param int $expires_in
   *   Seconds from now until the certificate expires.
   * @param int $days
   *   The days the step requires.
   * @param \Drupal\integration_report\Result\ResultStatus $status
   *   The expected status.
   * @param string $message
   *   The expected message.
   * @param bool $trusted
   *   Whether the certificate is trusted.
   */
  #[DataProvider('dataProviderRun')]
  public function testRun(int $expires_in, int $days, ResultStatus $status, string $message, bool $trusted = TRUE): void {
    $expiry = static::NOW + $expires_in;
    $step = new CertificateExpiryStep('certificate', 'Certificate is valid', 'api.example.com', 8443, $days, $this->createReader('api.example.com', 8443, new Certificate($expiry, $trusted)), $this->createTime());

    $result = $step->run($this->createContext());

    $this->assertSame($status, $result->status);
    $this->assertSame($message, (string) $result->message);
    $this->assertSame($status === ResultStatus::Pass ? $expiry : NULL, $result->value);
  }

  /**
   * Data provider for testRun().
   *
   * @return array<string, array{0: int, 1: int, 2: \Drupal\integration_report\Result\ResultStatus, 3: string, 4?: bool}>
   *   The seconds until expiry, the days required, the status, the message
   *   and whether the certificate is trusted.
   */
  public static function dataProviderRun(): array {
    $day = CertificateExpiryStep::DAY;

    return [
      'expires well after the limit' => [90 * $day, 14, ResultStatus::Pass, 'The certificate of api.example.com:8443 expires on 2026-04-01, in 90 days.'],
      'expires exactly at the limit' => [14 * $day, 14, ResultStatus::Pass, 'The certificate of api.example.com:8443 expires on 2026-01-15, in 14 days.'],
      'expires 1 second before the limit' => [14 * $day - 1, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 expires on 2026-01-14, in 13 days, which is within 14 days.'],
      'expires tomorrow' => [$day, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 expires on 2026-01-02, in 1 day, which is within 14 days.'],
      'expires now' => [0, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 expired on 2026-01-01.'],
      'expired last month' => [-31 * $day, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 expired on 2025-12-01.'],
      'untrusted and expired' => [-31 * $day, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 expired on 2025-12-01.', FALSE],
      'untrusted and valid' => [90 * $day, 14, ResultStatus::Fail, 'The certificate of api.example.com:8443 is not trusted or does not match the host name.', FALSE],
      'no days required' => [3600, 0, ResultStatus::Pass, 'The certificate of api.example.com:8443 expires on 2026-01-01, in 0 days.'],
      '1 day required' => [3600, 1, ResultStatus::Fail, 'The certificate of api.example.com:8443 expires on 2026-01-01, in 0 days, which is within 1 day.'],
    ];
  }

  /**
   * Test that an unreadable certificate fails without the error text.
   */
  public function testUnreadableCertificate(): void {
    $reader = $this->createMock(CertificateReaderInterface::class);
    $reader->method('read')->willThrowException(new CertificateReadException('Secret token abc123 rejected.'));
    $step = new CertificateExpiryStep('certificate', 'Certificate is valid', 'api.example.com', 443, 14, $reader, $this->createTime());

    $result = $step->run($this->createContext());

    $this->assertSame(ResultStatus::Fail, $result->status);
    $this->assertSame('Could not read the certificate of api.example.com:443.', (string) $result->message);
    $this->assertStringNotContainsString('abc123', (string) $result->message);
  }

  /**
   * Test the defaults of the step.
   */
  public function testDefaults(): void {
    $step = new CertificateExpiryStep('certificate', 'Certificate is valid', 'api.example.com');

    $this->assertSame('certificate', $step->id());
    $this->assertSame('Certificate is valid', $step->label());

    $reader = new \ReflectionProperty($step, 'reader');
    $this->assertInstanceOf('Drupal\integration_report\Certificate\StreamCertificateReader', $reader->getValue($step));

    $port = new \ReflectionProperty($step, 'port');
    $this->assertSame(443, $port->getValue($step));

    $days = new \ReflectionProperty($step, 'days');
    $this->assertSame(14, $days->getValue($step));

    $time = new \ReflectionProperty($step, 'time');
    $this->assertInstanceOf(TimeInterface::class, $time->getValue($step));
  }

  /**
   * Creates a reader that expects the host and port and returns a certificate.
   *
   * @param string $host
   *   The expected host.
   * @param int $port
   *   The expected port.
   * @param \Drupal\integration_report\Certificate\Certificate $certificate
   *   The certificate to return.
   */
  protected function createReader(string $host, int $port, Certificate $certificate): CertificateReaderInterface {
    $reader = $this->createMock(CertificateReaderInterface::class);
    $reader->expects($this->once())->method('read')->with($host, $port)->willReturn($certificate);

    return $reader;
  }

  /**
   * Creates a time service that returns NOW.
   */
  protected function createTime(): TimeInterface {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getCurrentTime')->willReturn(static::NOW);

    return $time;
  }

  /**
   * Creates a step context with an unused HTTP client.
   */
  protected function createContext(): StepContext {
    return new StepContext($this->createMock(ClientInterface::class));
  }

}
