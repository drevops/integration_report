<?php

declare(strict_types=1);

namespace Drupal\integration_report_example\Plugin\Integration;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Step\HttpStatusStep;

/**
 * Example integration that attaches a library to the report page.
 *
 * @codeCoverageIgnore
 */
#[Integration(
  id: 'integration_report_example_library',
  label: new TranslatableMarkup('Example with a library'),
  description: new TranslatableMarkup('Attaches a library to the report page - open the browser developer tools to see its message.'),
  weight: 1,
  libraries: ['integration_report_example/example'],
)]
class ExampleLibraryIntegration extends IntegrationBase {

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $integration->check('reachable', $this->t('Example site answers'))
      ->step(new HttpStatusStep('home_page', $this->t('Home page answers'), 'http://example.com'));
  }

}
