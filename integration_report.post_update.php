<?php

/**
 * @file
 * Post update functions for Integration Report.
 */

declare(strict_types=1);

use Drupal\Core\Config\FileStorage;

/**
 * Installs the settings of scheduled runs and notifications.
 */
function integration_report_post_update_install_settings(): void {
  $config = \Drupal::configFactory()->getEditable('integration_report.settings');

  if (!$config->isNew()) {
    return;
  }

  $path = \Drupal::service('extension.list.module')->getPath('integration_report') . '/config/install';
  $data = (new FileStorage($path))->read('integration_report.settings');

  if (is_array($data)) {
    $config->setData($data)->save();
  }
}
