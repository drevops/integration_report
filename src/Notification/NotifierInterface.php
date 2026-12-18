<?php

declare(strict_types=1);

namespace Drupal\integration_report\Notification;

/**
 * Sends a notification about the checks that changed in a run.
 *
 * The scheduled runner calls every service with the
 * 'integration_report.notifier' tag after a run in which a check started
 * failing or recovered.
 */
interface NotifierInterface {

  /**
   * The service tag of notifiers.
   */
  const string TAG = 'integration_report.notifier';

  /**
   * Sends the notification.
   *
   * @param \Drupal\integration_report\Notification\Notification $notification
   *   The notification, with at least 1 change.
   */
  public function notify(Notification $notification): void;

}
