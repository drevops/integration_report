<?php

declare(strict_types=1);

namespace Drupal\integration_report\Schedule;

/**
 * Thrown when a scheduled run starts while another run holds the lock.
 */
class RunInProgressException extends \RuntimeException {

}
