<?php

declare(strict_types=1);

namespace Drupal\integration_report\Result;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The result of 1 integration: the results of its checks.
 */
final readonly class IntegrationResult {

  /**
   * Constructs an IntegrationResult.
   *
   * @param string $integrationId
   *   The plugin ID of the integration.
   * @param list<\Drupal\integration_report\Result\CheckResult> $checkResults
   *   The results of the checks.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the integration.
   */
  public function __construct(
    public string $integrationId,
    public array $checkResults,
    public string|TranslatableMarkup $label = '',
  ) {}

  /**
   * Returns the worst status of the checks, or Pass when there are none.
   */
  public function status(): ResultStatus {
    return ResultStatus::worst(...array_map(static fn(CheckResult $check_result): ResultStatus => $check_result->status(), $this->checkResults));
  }

}
