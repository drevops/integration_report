<?php

declare(strict_types=1);

namespace Drupal\integration_report;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Base class for integration reports.
 *
 * Report implementations extend this class.
 */
abstract class IntegrationReportBase implements IntegrationReportInterface {

  use IntegrationReportHelperTrait;
  use StringTranslationTrait;

  /**
   * Name of the report, set by info().
   *
   * @var string|\Drupal\Core\StringTranslation\TranslatableMarkup
   */
  protected mixed $name = '';

  /**
   * Description of the report, set by info().
   *
   * @var string|\Drupal\Core\StringTranslation\TranslatableMarkup
   */
  protected mixed $description = '';

  /**
   * Javascript file for the report, set by info().
   */
  protected ?string $js = NULL;

  /**
   * Libraries that the report page attaches, set by info().
   *
   * @var array<int, string>
   */
  protected array $libraries = [];

  /**
   * Whether to use the callback in the report, set by info().
   */
  protected bool $useCallback = TRUE;

  /**
   * Whether the status callback needs to be performed over https.
   *
   * If NULL, then the current protocol will be used.
   */
  protected ?bool $secureCallback = NULL;

  /**
   * Whether the status check is available in this environment.
   */
  protected bool $access = TRUE;

  /**
   * Populates the report properties from info().
   *
   * @throws \ReflectionException
   */
  public function __construct(TranslationInterface $translation, RendererInterface $renderer) {
    $this->stringTranslation = $translation;
    $this->renderer = $renderer;

    $info = $this->info();

    $this->name = $info['name'] ?? '';
    $this->description = $info['description'] ?? '';
    $this->js = $info['js'] ?? NULL;
    $this->libraries = array_values((array) ($info['libraries'] ?? []));
    $this->useCallback = $info['use_callback'] ?? TRUE;
    $this->secureCallback = $info['secure_callback'] ?? NULL;
    $this->access = $info['access'] ?? TRUE;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(string|TranslatableMarkup $name): void {
    $this->name = $name;
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string|TranslatableMarkup {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setJs(string $js_path): void {
    $this->js = $js_path;
  }

  /**
   * {@inheritDoc}
   */
  public function getJs(): ?string {
    return $this->js;
  }

  /**
   * {@inheritDoc}
   */
  public function setLibraries(array $libraries): void {
    $this->libraries = array_values($libraries);
  }

  /**
   * {@inheritDoc}
   */
  public function getLibraries(): array {
    return $this->libraries;
  }

  /**
   * {@inheritDoc}
   */
  public function setDescription(string|TranslatableMarkup $description): void {
    $this->description = $description;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string|TranslatableMarkup {
    return $this->description;
  }

  /**
   * {@inheritDoc}
   */
  public function setSecureCallback(?bool $secure_callback = NULL): void {
    $this->secureCallback = $secure_callback;
  }

  /**
   * {@inheritDoc}
   */
  public function isSecureCallback(): ?bool {
    return $this->secureCallback;
  }

  /**
   * {@inheritDoc}
   */
  public function setUseCallback(bool $use_callback): void {
    $this->useCallback = $use_callback;
  }

  /**
   * {@inheritDoc}
   */
  public function isUseCallback(): bool {
    return $this->useCallback;
  }

  /**
   * {@inheritdoc}
   */
  public function setAccess(bool $access): void {
    $this->access = $access;
  }

  /**
   * {@inheritdoc}
   */
  public function access(): bool {
    return $this->access;
  }

  /**
   * {@inheritdoc}
   *
   * @throws \ReflectionException
   * @throws \Exception
   */
  public function menuCallback(): string {
    $start_time = round(microtime(TRUE) * 1000);
    $results = $this->callback();
    $results['time'] = round(microtime(TRUE) * 1000) - $start_time;

    $results['class'] = static::getShortClassName($this);
    // The type distinguishes report postMessages from other messages.
    $results['type'] = 'IntegrationReportHandler';

    if (isset($results['messages'])) {
      $element = [
        '#theme' => 'item_list',
        '#items' => $results['messages'],
        '#title' => '',
        '#type' => 'ul',
        '#attributes' => [],
      ];
      $results['message'] = $this->render($element);
    }
    else {
      $results['message'] = '';
    }

    $encoded_js_result = Json::encode($results);

    return '<!DOCTYPE html><head><script type="text/javascript">parent.postMessage(' . $encoded_js_result . ', window.location.origin);</script></head><body></body></html>';
  }

  /**
   * {@inheritdoc}
   *
   * @throws \ReflectionException
   */
  public function callback(): array {
    return [
      'success' => FALSE,
      'messages' => [
        $this->t('Specify a callback for status %class or set "use_callback" to FALSE in status info.', [
          '%class' => static::getShortClassName($this),
        ]),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @throws \ReflectionException
   */
  public function info(): array {
    return [
      'name' => $this->t('Missing info hook'),
      'description' => $this->t('Please specify an info hook for status %class.', [
        '%class' => static::getShortClassName($this),
      ]),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function statusPage(): string {
    return '';
  }

}
