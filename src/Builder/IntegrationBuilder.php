<?php

declare(strict_types=1);

namespace Drupal\integration_report\Builder;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Definition\CheckDefinition;

/**
 * Collects the checks of an integration.
 *
 * An integration plugin receives the builder in define() and adds its checks.
 *
 * @code
 * public function define(IntegrationBuilder $integration): void {
 *   $integration->check('api', $this->t('Payments API'))
 *     ->step(new HttpStatusStep('reachable', $this->t('API answers'), 'https://api.example.com/health'));
 * }
 * @endcode
 */
final class IntegrationBuilder {

  /**
   * The pattern that check IDs, step IDs and server call names match.
   */
  const string ID_PATTERN = '/^[a-z0-9_]+$/D';

  /**
   * The check builders, keyed by check ID, in the order they were added.
   *
   * @var array<string, \Drupal\integration_report\Builder\CheckBuilder>
   */
  protected array $checks = [];

  /**
   * Adds a check and returns its builder.
   *
   * @param string $id
   *   The ID of the check: lowercase letters, digits and underscores, unique
   *   within the integration.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the check on the report page.
   *
   * @throws \InvalidArgumentException
   *   When the ID is invalid or already used.
   */
  public function check(string $id, string|TranslatableMarkup $label): CheckBuilder {
    if (isset($this->checks[$id])) {
      throw new \InvalidArgumentException(sprintf('The integration already has a check with ID "%s".', $id));
    }

    $this->checks[$id] = new CheckBuilder($id, $label);

    return $this->checks[$id];
  }

  /**
   * Returns the checks, in the order they were added.
   *
   * @return list<\Drupal\integration_report\Definition\CheckDefinition>
   *   The checks.
   *
   * @throws \LogicException
   *   When a check has neither server steps nor a browser script, or when a
   *   browser check runs only on the schedule.
   */
  public function build(): array {
    return array_values(array_map(static fn(CheckBuilder $check): CheckDefinition => $check->build(), $this->checks));
  }

  /**
   * Throws when an ID does not match ID_PATTERN.
   *
   * @param string $id
   *   The ID.
   * @param string $kind
   *   What the ID belongs to, for the exception message.
   *
   * @throws \InvalidArgumentException
   *   When the ID is invalid.
   */
  public static function assertValidId(string $id, string $kind): void {
    if (preg_match(self::ID_PATTERN, $id) !== 1) {
      throw new \InvalidArgumentException(sprintf('The %s ID "%s" must contain only lowercase letters, digits and underscores.', $kind, $id));
    }
  }

}
