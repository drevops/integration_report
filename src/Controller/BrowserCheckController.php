<?php

declare(strict_types=1);

namespace Drupal\integration_report\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Utility\Error;
use Drupal\integration_report\Browser\BrowserPageRendererInterface;
use Drupal\integration_report\Builder\IntegrationBuilder;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\ServerCall\ServerCallHandlerInterface;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the frame page and the server calls of browser checks.
 */
class BrowserCheckController extends ControllerBase {

  /**
   * The largest server call body that the site accepts, in bytes.
   */
  const int MAX_PAYLOAD_SIZE = 65536;

  /**
   * Headers of every response.
   */
  const array NO_CACHE_HEADERS = ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache', 'Expires' => '-1'];

  /**
   * The Content-Security-Policy of the frame page.
   *
   * The sandbox without 'allow-same-origin' gives the page an opaque origin,
   * also when someone opens its URL directly.
   */
  const string BROWSER_POLICY = "sandbox allow-scripts; frame-ancestors 'self'; form-action 'none'; base-uri 'none'; object-src 'none'";

  /**
   * Constructs the controller. ControllerBase::create() autowires it.
   *
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $integrationManager
   *   The integration plugin manager.
   * @param \Drupal\integration_report\Browser\BrowserPageRendererInterface $browserPageRenderer
   *   The renderer of the frame page.
   */
  public function __construct(
    protected IntegrationPluginManagerInterface $integrationManager,
    protected BrowserPageRendererInterface $browserPageRenderer,
  ) {}

  /**
   * Returns the page that the frame of a browser check loads.
   *
   * @param string $integration
   *   The integration plugin ID.
   * @param string $check
   *   The check ID.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The route match.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The page, sandboxed by its Content-Security-Policy.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the integration or the check has no access.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the integration or the browser check does not exist.
   */
  public function page(string $integration, string $check, Request $request, RouteMatchInterface $route_match): Response {
    $plugin = $this->loadIntegration($integration);
    $definition = $this->loadBrowserCheck($plugin, $check);

    $content = $this->browserPageRenderer->render($plugin, $definition, $request, $route_match);

    return new Response($content, 200, static::NO_CACHE_HEADERS + [
      'Content-Type' => 'text/html; charset=UTF-8',
      'Content-Security-Policy' => static::BROWSER_POLICY,
    ]);
  }

  /**
   * Runs a server call of a browser check and returns its answer as JSON.
   *
   * @param string $integration
   *   The integration plugin ID.
   * @param string $check
   *   The check ID.
   * @param string $name
   *   The name of the server call.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request, with the payload as a JSON object in its body.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The answer, or an 'error' with a status code of 400, 404 or 500.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the integration or the check has no access.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the integration or the browser check does not exist.
   */
  public function serverCall(string $integration, string $check, string $name, Request $request): JsonResponse {
    $plugin = $this->loadIntegration($integration);
    $definition = $this->loadBrowserCheck($plugin, $check);

    if (preg_match(IntegrationBuilder::ID_PATTERN, $name) !== 1) {
      return $this->error('The server call name is invalid.', 400);
    }

    $handles_any = $plugin instanceof ServerCallHandlerInterface;

    if (!$handles_any && !in_array($name, $definition->browser?->serverCallNames() ?? [], TRUE)) {
      return $this->error('The check has no such server call.', 404);
    }

    $body = (string) $request->getContent();

    if (strlen($body) > static::MAX_PAYLOAD_SIZE) {
      return $this->error('The server call payload is too large.', 400);
    }

    // Decoding to arrays loses the difference between {"0": 1} and [1], so
    // the top-level type is checked on the decoded object first.
    if ($body !== '' && !json_decode($body) instanceof \stdClass) {
      return $this->error('The server call payload must be a JSON object.', 400);
    }

    $payload = $body === '' ? [] : (array) json_decode($body, TRUE);

    $call = new ServerCallRequest($name, $payload);

    try {
      $answer = $definition->browser?->handle($call);

      if (!$answer instanceof ServerCallResponse && $plugin instanceof ServerCallHandlerInterface) {
        $answer = $plugin->handleServerCall($definition->id, $call);
      }

      if (!$answer instanceof ServerCallResponse) {
        return $this->error('The check has no such server call.', 404);
      }

      $json = json_encode($answer, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    }
    catch (\Throwable $exception) {
      // The exception text can hold credentials or response data, so it goes
      // to the log and the script gets a generic error.
      Error::logException($this->getLogger('integration_report'), $exception);

      return $this->error('The server call failed. The site log has the details.', 500);
    }

    return JsonResponse::fromJsonString($json, 200, static::NO_CACHE_HEADERS);
  }

  /**
   * Returns an integration that the viewer can access.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the integration has no access.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When no integration has the ID.
   */
  protected function loadIntegration(string $id): IntegrationInterface {
    $integration = $this->integrationManager->getIntegration($id);

    if (!$integration instanceof IntegrationInterface) {
      throw new NotFoundHttpException();
    }

    if (!$integration->access()) {
      throw new AccessDeniedHttpException();
    }

    return $integration;
  }

  /**
   * Returns a browser check of an integration that the viewer can access.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the check has no access.
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the integration has no browser check with the ID.
   */
  protected function loadBrowserCheck(IntegrationInterface $integration, string $id): CheckDefinition {
    $check = $integration->getCheck($id);

    if (!$check instanceof CheckDefinition || !$check->isBrowser()) {
      throw new NotFoundHttpException();
    }

    if (!$check->access) {
      throw new AccessDeniedHttpException();
    }

    return $check;
  }

  /**
   * Returns a JSON error.
   *
   * @param string $message
   *   The error message for the script.
   * @param int $status
   *   The HTTP status code.
   */
  protected function error(string $message, int $status): JsonResponse {
    return new JsonResponse(['error' => $message], $status, static::NO_CACHE_HEADERS);
  }

}
