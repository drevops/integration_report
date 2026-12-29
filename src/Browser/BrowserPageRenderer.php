<?php

declare(strict_types=1);

namespace Drupal\integration_report\Browser;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\AttachmentsResponseProcessorInterface;
use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Render\MainContent\MainContentRendererInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Session\MetadataBag;
use Drupal\integration_report\Definition\BrowserDefinition;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the page that a browser check's frame loads, as an anonymous user.
 */
class BrowserPageRenderer implements BrowserPageRendererInterface {

  /**
   * Constructs a BrowserPageRenderer.
   *
   * @param \Drupal\Core\Session\AccountSwitcherInterface $accountSwitcher
   *   The account switcher.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   * @param \Drupal\Core\Render\MainContent\MainContentRendererInterface $htmlRenderer
   *   The renderer of full HTML pages.
   * @param \Drupal\Core\Render\AttachmentsResponseProcessorInterface $attachmentsProcessor
   *   The processor of HTML response attachments.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger, which holds the status messages of the viewer's session.
   * @param \Drupal\Core\Session\MetadataBag $sessionMetadata
   *   The session metadata, which holds the seed of the viewer's CSRF tokens.
   */
  public function __construct(
    protected AccountSwitcherInterface $accountSwitcher,
    protected RendererInterface $renderer,
    #[Autowire(service: 'main_content_renderer.html')]
    protected MainContentRendererInterface $htmlRenderer,
    #[Autowire(service: 'html_response.attachments_processor')]
    protected AttachmentsResponseProcessorInterface $attachmentsProcessor,
    protected MessengerInterface $messenger,
    protected MetadataBag $sessionMetadata,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function render(IntegrationInterface $integration, CheckDefinition $check, Request $request, RouteMatchInterface $route_match): string {
    if (!$check->browser instanceof BrowserDefinition) {
      throw new \InvalidArgumentException(sprintf('Check "%s" does not run in the browser.', $check->id));
    }

    $data = $check->browser->data instanceof \JsonSerializable ? Json::decode(Json::encode($check->browser->data)) : [];

    $content = [
      '#title' => $check->label,
      '#attached' => [
        'library' => ['integration_report/browser'],
        'drupalSettings' => [
          'integrationReport' => [
            'browser' => [
              'check' => $integration->getPluginId() . '/' . $check->id,
              'script' => $check->browser->script,
              'data' => is_array($data) ? $data : [],
            ],
          ],
        ],
      ],
    ];

    // The page, its blocks and its drupalSettings render for an anonymous
    // visitor, so nothing of the viewer's account reaches the frame. The
    // session stays the viewer's, so its status messages and the seed of its
    // CSRF tokens are put aside.
    $messages = $this->messenger->deleteAll();
    $token_seed = $this->sessionMetadata->getCsrfTokenSeed();
    $this->sessionMetadata->setCsrfTokenSeed('');
    $this->accountSwitcher->switchTo(new AnonymousUserSession());

    try {
      $response = $check->browser->page === BrowserPage::Anonymous ? $this->htmlRenderer->renderResponse($content, $request, $route_match) : $this->renderMinimal($content);

      if (!$response instanceof HtmlResponse) {
        throw new \UnexpectedValueException('The HTML renderer returned no HTML response.');
      }

      // Attachments process while the anonymous account is active, because
      // hook_js_settings_alter() adds settings of the current user.
      $processed = $this->attachmentsProcessor->processAttachments($response);

      if (!$processed instanceof Response) {
        throw new \UnexpectedValueException('The attachments processor returned no response.');
      }

      return (string) $processed->getContent();
    }
    finally {
      $this->accountSwitcher->switchBack();
      $this->sessionMetadata->setCsrfTokenSeed((string) $token_seed);

      foreach ($messages as $type => $type_messages) {
        foreach ($type_messages as $message) {
          $this->messenger->addMessage($message, $type, TRUE);
        }
      }
    }
  }

  /**
   * Renders an HTML page with an empty body and the given attachments.
   *
   * @param array<string, mixed> $content
   *   The main content render array, with '#title' and '#attached'.
   */
  protected function renderMinimal(array $content): HtmlResponse {
    $attached = $content['#attached'];

    // The attachments processor fills the head placeholder only when the page
    // has head elements. Full pages get these from system_page_attachments().
    $attached['html_head'][] = [['#tag' => 'meta', '#attributes' => ['charset' => 'utf-8']], 'charset'];
    $viewport = ['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1.0'];
    $attached['html_head'][] = [['#tag' => 'meta', '#attributes' => $viewport], 'viewport'];

    $html = [
      '#type' => 'html',
      'page' => [
        '#title' => $content['#title'],
        '#markup' => '',
      ],
      '#attached' => $attached,
    ];

    $markup = $this->renderer->renderInIsolation($html);

    $response = new HtmlResponse((string) $markup, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    $response->setAttachments($html['#attached']);

    return $response;
  }

}
