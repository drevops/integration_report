<?php

declare(strict_types=1);

namespace Drupal\integration_report\Storage;

/**
 * Stores the last result of each check that a scheduled run ran.
 */
interface ResultStoreInterface {

  /**
   * Returns the last result of a check.
   *
   * @param string $integration_id
   *   The integration plugin ID.
   * @param string $check_id
   *   The check ID.
   *
   * @return \Drupal\integration_report\Storage\StoredResult|null
   *   The result, or NULL when no scheduled run has stored one.
   *
   * @phpstan-impure
   */
  public function get(string $integration_id, string $check_id): ?StoredResult;

  /**
   * Returns the last result of every check that has one.
   *
   * @return array<string, \Drupal\integration_report\Storage\StoredResult>
   *   The results, keyed by the integration plugin ID and the check ID joined
   *   by '/'.
   *
   * @phpstan-impure
   */
  public function getAll(): array;

  /**
   * Stores the last result of a check.
   *
   * @param string $integration_id
   *   The integration plugin ID.
   * @param string $check_id
   *   The check ID.
   * @param \Drupal\integration_report\Storage\StoredResult $result
   *   The result.
   */
  public function set(string $integration_id, string $check_id, StoredResult $result): void;

}
