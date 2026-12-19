<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use Drupal\Component\Datetime\Time;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Certificate\CertificateReaderInterface;
use Drupal\integration_report\Certificate\CertificateReadException;
use Drupal\integration_report\Certificate\StreamCertificateReader;
use Drupal\integration_report\Result\StepResult;

/**
 * A step that fails when a host's TLS certificate expires within some days.
 *
 * An expired certificate fails as expired, whether or not it is trusted.
 * Any other certificate that doesn't verify against a trusted root and the
 * host name fails as untrusted.
 */
class CertificateExpiryStep extends StepBase {

  /**
   * Seconds in a day.
   */
  const int DAY = 86400;

  /**
   * The certificate reader.
   */
  protected readonly CertificateReaderInterface $reader;

  /**
   * The time service.
   */
  protected readonly TimeInterface $time;

  /**
   * Constructs a CertificateExpiryStep.
   *
   * @param string $id
   *   The ID of the step, unique within its check.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the step on the report page.
   * @param string $host
   *   The host whose certificate to read.
   * @param int $port
   *   The port of the TLS service.
   * @param int $days
   *   The step fails when the certificate expires within this many days.
   * @param \Drupal\integration_report\Certificate\CertificateReaderInterface|null $reader
   *   The certificate reader, or NULL for a StreamCertificateReader.
   * @param \Drupal\Component\Datetime\TimeInterface|null $time
   *   The time service, or NULL for the system time.
   */
  public function __construct(
    string $id,
    string|TranslatableMarkup $label,
    protected readonly string $host,
    protected readonly int $port = 443,
    protected readonly int $days = 14,
    ?CertificateReaderInterface $reader = NULL,
    ?TimeInterface $time = NULL,
  ) {
    parent::__construct($id, $label);
    $this->reader = $reader ?? new StreamCertificateReader();
    $this->time = $time ?? new Time();
  }

  /**
   * {@inheritdoc}
   *
   * A passing result carries the expiry timestamp as its value.
   */
  public function run(StepContext $context): StepResult {
    $arguments = ['@host' => $this->host, '@port' => $this->port];

    try {
      $certificate = $this->reader->read($this->host, $this->port);
    }
    catch (CertificateReadException) {
      return StepResult::fail($this->t('Could not read the certificate of @host:@port.', $arguments));
    }

    $expiry = $certificate->expiry;
    $remaining = $expiry - $this->time->getCurrentTime();
    $arguments += [
      '@date' => gmdate('Y-m-d', $expiry),
      '@remaining' => $this->formatPlural(intdiv(max(0, $remaining), static::DAY), '1 day', '@count days'),
      '@limit' => $this->formatPlural($this->days, '1 day', '@count days'),
    ];

    if ($remaining <= 0) {
      return StepResult::fail($this->t('The certificate of @host:@port expired on @date.', $arguments));
    }

    // An untrusted certificate's date can come from anyone on the network
    // path, so it can't pass the step.
    if (!$certificate->trusted) {
      return StepResult::fail($this->t('The certificate of @host:@port is not trusted or does not match the host name.', $arguments));
    }

    if ($remaining < $this->days * static::DAY) {
      return StepResult::fail($this->t('The certificate of @host:@port expires on @date, in @remaining, which is within @limit.', $arguments));
    }

    return StepResult::pass($this->t('The certificate of @host:@port expires on @date, in @remaining.', $arguments), $expiry);
  }

}
