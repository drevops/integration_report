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
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks of the report page.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'integration_report_integration' => [
        'variables' => [
          'integration_id' => '',
          'label' => '',
          'summary' => '',
          'region_id' => '',
          'status' => 'pending',
          'expanded' => FALSE,
          'message' => NULL,
          'checks' => [],
          'content' => [],
        ],
      ],
      'integration_report_check' => [
        'variables' => [
          'check_key' => '',
          'label' => '',
          'summary' => '',
          'region_id' => '',
          'status' => '',
          'status_text' => '',
          'last_run' => NULL,
          'last_run_status' => '',
          'frame' => [],
        ],
      ],
    ];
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
