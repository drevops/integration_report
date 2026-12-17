<?php

declare(strict_types=1);

namespace Drupal\integration_report_example\Plugin\Integration;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Attribute\Integration;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\IntegrationBase;
use Drupal\integration_report\Result\StepResult;
use Drupal\integration_report\Step\CallbackStep;
use Drupal\integration_report\Step\HttpStatusStep;
use Drupal\integration_report\Step\ResponseContainsStep;
use Drupal\integration_report\Step\StepContext;
use Psr\Http\Message\ResponseInterface;

/**
 * Example integration with 2 checks of example.com.
 *
 * @codeCoverageIgnore
 */
#[Integration(
  id: 'integration_report_example_site',
  label: new TranslatableMarkup('Example site'),
  description: new TranslatableMarkup('Checks example.com with shipped and custom steps.'),
)]
class ExampleSiteIntegration extends IntegrationBase {

  /**
   * The URL that both checks request.
   */
  const URL = 'http://example.com';

  /**
   * {@inheritdoc}
   */
  public function define(IntegrationBuilder $integration): void {
    $integration->check('home_page', $this->t('Home page'))
      ->description($this->t('The home page answers and shows its heading.'))
      ->step(new HttpStatusStep('reachable', $this->t('Home page answers'), static::URL))
      ->step(new ResponseContainsStep('heading', $this->t('Home page shows its heading'), static::URL, 'Example Domain'));

    $integration->check('content_type', $this->t('Content type'))
      ->description($this->t('A custom step reads the response of the step before it.'))
      ->step(new HttpStatusStep('reachable', $this->t('Home page answers'), static::URL))
      ->step(new CallbackStep('html', $this->t('Home page is HTML'), $this->checkContentType(...)));
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#markup' => '<div class="extra-status-markup">Optional footer markup from the example site integration</div>',
    ];
  }

  /**
   * Passes when the 'reachable' step got an HTML response.
   *
   * @param \Drupal\integration_report\Step\StepContext $context
   *   The context with the result of the 'reachable' step.
   */
  protected function checkContentType(StepContext $context): StepResult {
    $response = $context->value('reachable');

    if (!$response instanceof ResponseInterface) {
      return StepResult::fail($this->t('The home page response is missing.'));
    }

    $type = $response->getHeaderLine('Content-Type');

    return str_starts_with($type, 'text/html') ? StepResult::pass($this->t('The content type is @type.', ['@type' => $type])) : StepResult::fail($this->t('The content type is @type instead of HTML.', ['@type' => $type]));
  }

}
