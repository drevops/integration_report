<?php

declare(strict_types=1);

namespace Drupal\integration_report\Step;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * A temporary stream that takes a response body up to a size limit.
 *
 * The HTTP client writes decoded data, so the limit applies to the size of
 * the body after decompression.
 */
final class LimitedBodyStream implements StreamInterface {

  use StreamDecoratorTrait;

  /**
   * The stream that holds the body.
   */
  protected StreamInterface $stream;

  /**
   * The number of bytes written since the last reset.
   */
  protected int $written;

  /**
   * Whether a write went over the limit since the last reset.
   */
  protected bool $exceeded;

  /**
   * Constructs a LimitedBodyStream.
   *
   * @param int $limit
   *   The largest body, in bytes.
   */
  public function __construct(
    protected readonly int $limit,
  ) {
    $this->reset();
  }

  /**
   * Empties the stream, so the next response starts with no data.
   */
  public function reset(): void {
    $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    $this->written = 0;
    $this->exceeded = FALSE;
  }

  /**
   * Returns whether a write went over the limit since the last reset.
   */
  public function isExceeded(): bool {
    return $this->exceeded;
  }

  /**
   * {@inheritdoc}
   */
  public function write(string $string): int {
    // An incomplete write makes the HTTP client stop the transfer.
    if ($this->exceeded || $this->written + strlen($string) > $this->limit) {
      $this->exceeded = TRUE;

      return 0;
    }

    $written = $this->stream->write($string);
    $this->written += $written;

    return $written;
  }

}
