<?php

declare(strict_types=1);

namespace Drupal\integration_report_test;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\integration_report\IntegrationReportBase;

/**
 * Report whose output comes from the 'integration_report_test.payload' state.
 *
 * The state value is an array with these optional keys:
 * - 'access' (bool): the report access. Defaults to TRUE.
 * - 'js' (string): a file name in the module 'js' directory.
 * - 'libraries' (string[]): libraries that the report page attaches.
 * - 'success' (bool): the callback result. Defaults to TRUE.
 * - 'messages' (string[]): callback messages, escaped by Twig.
 * - 'markup_messages' (string[]): callback messages passed as Markup.
 * - 'status_page' (string): the statusPage() markup.
 */
class IntegrationReportTestPayload extends IntegrationReportBase {

  /**
   * Constructs the report.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $extensionList
   *   The module extension list service.
   */
  public function __construct(
    TranslationInterface $translation,
    RendererInterface $renderer,
    protected StateInterface $state,
    protected ModuleExtensionList $extensionList,
  ) {
    parent::__construct($translation, $renderer);
  }

  /**
   * {@inheritdoc}
   */
  public function info(): array {
    $payload = $this->payload();
    $js = NULL;

    if (!empty($payload['js'])) {
      $js = Url::fromUserInput('/' . $this->extensionList->getPath('integration_report_test') . '/js/' . $payload['js'])->toString();
    }

    return [
      'name' => 'Payload test report',
      'description' => 'Payload test report description',
      'js' => $js,
      'libraries' => $payload['libraries'] ?? [],
      'access' => $payload['access'] ?? TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function callback(): array {
    $payload = $this->payload();
    $markup_messages = array_map(Markup::create(...), $payload['markup_messages'] ?? []);

    return [
      'success' => $payload['success'] ?? TRUE,
      'messages' => array_merge($payload['messages'] ?? [], $markup_messages),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function statusPage(): string {
    return $this->payload()['status_page'] ?? '';
  }

  /**
   * Returns the payload from state.
   *
   * @return array<string, mixed>
   *   The payload.
   */
  protected function payload(): array {
    return $this->state->get('integration_report_test.payload', []);
  }

}
