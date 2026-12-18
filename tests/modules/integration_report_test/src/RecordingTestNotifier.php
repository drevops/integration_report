<?php

declare(strict_types=1);

namespace Drupal\integration_report_test;

use Drupal\Core\State\StateInterface;
use Drupal\integration_report\Notification\CheckChange;
use Drupal\integration_report\Notification\Notification;
use Drupal\integration_report\Notification\NotifierInterface;

/**
 * Notifier that records each notification in state.
 *
 * Each notification appends a list of '{integration}/{check}:{change}' strings
 * to the 'integration_report_test.notifications' state value. While the
 * 'integration_report_test.notifier_throws' state value is TRUE, it throws
 * after recording.
 */
class RecordingTestNotifier implements NotifierInterface {

  /**
   * Constructs the notifier.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function notify(Notification $notification): void {
    $notifications = $this->state->get('integration_report_test.notifications', []);
    $notifications[] = array_map(static fn(CheckChange $change): string => $change->integration->integrationId . '/' . $change->check->checkId . ':' . $change->change->value, $notification->changes);
    $this->state->set('integration_report_test.notifications', $notifications);

    if ($this->state->get('integration_report_test.notifier_throws', FALSE) === TRUE) {
      throw new \RuntimeException('The recording notifier failed.');
    }
  }

}
