<?php

declare(strict_types=1);

namespace Drupal\integration_report\Storage;

use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;

/**
 * Stores the last result of each check in a key-value collection.
 *
 * Each value is the array of StoredResult::toArray(), so renaming the class
 * leaves the stored values readable.
 */
class ResultStore implements ResultStoreInterface {

  /**
   * The key-value collection.
   */
  const string COLLECTION = 'integration_report.last_results';

  /**
   * The key-value store of the collection.
   */
  protected KeyValueStoreInterface $store;

  /**
   * Constructs a ResultStore.
   *
   * @param \Drupal\Core\KeyValueStore\KeyValueFactoryInterface $key_value_factory
   *   The key-value factory.
   */
  public function __construct(KeyValueFactoryInterface $key_value_factory) {
    $this->store = $key_value_factory->get(static::COLLECTION);
  }

  /**
   * {@inheritdoc}
   */
  public function get(string $integration_id, string $check_id): ?StoredResult {
    return $this->hydrate($this->store->get($this->key($integration_id, $check_id)));
  }

  /**
   * {@inheritdoc}
   */
  public function getAll(): array {
    $results = [];

    foreach ($this->store->getAll() as $key => $values) {
      $result = $this->hydrate($values);

      if ($result instanceof StoredResult) {
        $results[(string) $key] = $result;
      }
    }

    ksort($results);

    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function set(string $integration_id, string $check_id, StoredResult $result): void {
    $this->store->set($this->key($integration_id, $check_id), $result->toArray());
  }

  /**
   * Returns the key of a check.
   *
   * @param string $integration_id
   *   The integration plugin ID.
   * @param string $check_id
   *   The check ID.
   *
   * @return string
   *   The integration plugin ID and the check ID, joined by '/'.
   */
  protected function key(string $integration_id, string $check_id): string {
    return $integration_id . '/' . $check_id;
  }

  /**
   * Returns the stored result of a stored value.
   *
   * @param mixed $values
   *   The stored value.
   *
   * @return \Drupal\integration_report\Storage\StoredResult|null
   *   The stored result, or NULL when the value is not one.
   */
  protected function hydrate(mixed $values): ?StoredResult {
    return is_array($values) ? StoredResult::fromArray($values) : NULL;
  }

}
