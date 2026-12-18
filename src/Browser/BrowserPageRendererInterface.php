<?php

declare(strict_types=1);

namespace Drupal\integration_report\Browser;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Renders the page that a browser check's frame loads.
 */
interface BrowserPageRendererInterface {

  /**
   * Renders the page of a browser check as an anonymous user.
   *
   * The page carries the IntegrationReport API, which loads the check's
   * script, and the check's data in drupalSettings.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   * @param \Drupal\integration_report\Definition\CheckDefinition $check
   *   The browser check.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The HTML of the page, with its attachments processed.
   *
   * @throws \InvalidArgumentException
   *   When the check is not a browser check.
   */
  public function render(IntegrationInterface $integration, CheckDefinition $check, Request $request, RouteMatchInterface $route_match): string;

}
