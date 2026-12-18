<?php

declare(strict_types=1);

namespace Drupal\integration_report\ServerCall;

/**
 * Handles the server calls that no check lists by name.
 *
 * An integration implements this interface to take any server call of its
 * browser checks. The report page then forwards every name to the site.
 */
interface ServerCallHandlerInterface {

  /**
   * Handles a server call of a browser check.
   *
   * @param string $check_id
   *   The ID of the browser check that sent the call.
   * @param \Drupal\integration_report\ServerCall\ServerCallRequest $request
   *   The name and the payload of the call.
   *
   * @return \Drupal\integration_report\ServerCall\ServerCallResponse
   *   The answer for the script.
   *
   * @throws \InvalidArgumentException
   *   When the name or the payload is not one the integration handles.
   */
  public function handleServerCall(string $check_id, ServerCallRequest $request): ServerCallResponse;

}
