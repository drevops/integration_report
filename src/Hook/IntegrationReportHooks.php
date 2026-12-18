<?php

declare(strict_types=1);

namespace Drupal\integration_report\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\integration_report\Notification\EmailNotifier;
use Drupal\integration_report\Schedule\ScheduledRunnerInterface;

/**
 * Hook implementations for Integration Report.
 */
class IntegrationReportHooks {

  /**
   * Constructs the hook implementations.
   *
   * @param \Drupal\integration_report\Schedule\ScheduledRunnerInterface $scheduledRunner
   *   The scheduled runner.
   */
  public function __construct(
    protected ScheduledRunnerInterface $scheduledRunner,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->scheduledRunner->runIfDue();
  }

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key !== EmailNotifier::MAIL_KEY) {
      return;
    }

    $message['subject'] = $params['subject'] ?? '';
    $message['body'] = array_merge($message['body'] ?? [], $params['body'] ?? []);
  }

}
