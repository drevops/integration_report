<?php

declare(strict_types=1);

namespace Drupal\integration_report\Definition;

use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\ServerCall\ServerCallRequest;
use Drupal\integration_report\ServerCall\ServerCallResponse;

/**
 * How a browser check runs: its script, its page, its data and server calls.
 *
 * Built by \Drupal\integration_report\Builder\CheckBuilder::browser().
 */
final readonly class BrowserDefinition {

  /**
   * Constructs a BrowserDefinition.
   *
   * @param string $script
   *   The URL of the script that runs the check's steps.
   * @param \Drupal\integration_report\Browser\BrowserPage $page
   *   What the frame loads before the script.
   * @param \JsonSerializable|null $data
   *   The values that the script reads, or NULL for none.
   * @param array<string, \Closure(\Drupal\integration_report\ServerCall\ServerCallRequest): \Drupal\integration_report\ServerCall\ServerCallResponse> $serverCalls
   *   The server call handlers, keyed by name.
   */
  public function __construct(
    public string $script,
    public BrowserPage $page = BrowserPage::Minimal,
    public ?\JsonSerializable $data = NULL,
    public array $serverCalls = [],
  ) {}

  /**
   * Returns the names of the server calls, in the order they were added.
   *
   * @return list<string>
   *   The names.
   */
  public function serverCallNames(): array {
    // PHP turns a numeric name such as '123' into an integer key.
    return array_map(strval(...), array_keys($this->serverCalls));
  }

  /**
   * Runs the handler of a named server call.
   *
   * @param \Drupal\integration_report\ServerCall\ServerCallRequest $request
   *   The call.
   *
   * @return \Drupal\integration_report\ServerCall\ServerCallResponse|null
   *   The answer, or NULL when no handler has the call's name.
   */
  public function handle(ServerCallRequest $request): ?ServerCallResponse {
    $handler = $this->serverCalls[$request->name] ?? NULL;

    return $handler === NULL ? NULL : $handler($request);
  }

}
