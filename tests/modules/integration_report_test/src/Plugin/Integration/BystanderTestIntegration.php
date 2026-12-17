<?php

declare(strict_types=1);

namespace Drupal\integration_report_test\Plugin\Integration;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;

/**
 * Integration with 1 check that always fails, as a target for forged results.
 */
#[Integration(
  id: 'integration_report_test_bystander',
  label: new TranslatableMarkup('Bystander test integration'),
  description: new TranslatableMarkup('Bystander test integration description'),
)]
class BystanderTestIntegration extends IntegrationBase {

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $integration->check('bystander', 'Bystander check')
      ->step(new CallbackStep('fails', 'Always fails', static fn(): StepResult => StepResult::fail('The bystander check failed.')));
  }

}
