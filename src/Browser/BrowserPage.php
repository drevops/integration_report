<?php

declare(strict_types=1);

namespace Drupal\integration_report\Browser;

/**
 * What the frame of a browser check loads before the check's script.
 *
 * The page renders as an anonymous visitor would get it.
 */
enum BrowserPage: string {

  // Drupal core JavaScript and the anonymous drupalSettings, without the
  // theme's regions and blocks.
  case Minimal = 'minimal';

  // The full page of an anonymous visitor: the front-end theme, its blocks
  // and the site-wide scripts.
  case Anonymous = 'anonymous';

}
