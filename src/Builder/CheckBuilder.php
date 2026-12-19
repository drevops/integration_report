<?php

declare(strict_types=1);

namespace Drupal\integration_report\Builder;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\integration_report\Browser\BrowserPage;
use Drupal\integration_report\Definition\BrowserDefinition;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\Definition\RunOn;
use Drupal\integration_report\Step\StepInterface;

/**
 * Collects the steps and settings of 1 check.
 *
 * A check is a server check, whose steps run on the site, or a browser check,
 * whose script runs its steps in an isolated frame of the report page.
 *
 * Returned by IntegrationBuilder::check().
 */
final class CheckBuilder {

  /**
   * The text under the label.
   */
  protected string|TranslatableMarkup $description = '';

  /**
   * The steps, keyed by step ID, in the order they run.
   *
   * @var array<string, \Drupal\integration_report\Step\StepInterface>
   */
  protected array $steps = [];

  /**
   * The time in milliseconds from which a passing check counts as slow.
   */
  protected int $slowAfter = CheckDefinition::DEFAULT_SLOW_AFTER;

  /**
   * Whether the check is available in this environment.
   */
  protected bool $access = TRUE;

  /**
   * When the check runs.
   */
  protected RunOn $runOn = RunOn::Both;

  /**
   * The URL of the browser script, or NULL for a server check.
   */
  protected ?string $script = NULL;

  /**
   * What the browser frame loads before the script.
   */
  protected BrowserPage $page = BrowserPage::Minimal;

  /**
   * The values that the browser script reads.
   */
  protected ?\JsonSerializable $data = NULL;

  /**
   * The server call handlers, keyed by name.
   *
   * @var array<string, \Closure(\Drupal\integration_report\ServerCall\ServerCallRequest): \Drupal\integration_report\ServerCall\ServerCallResponse>
   */
  protected array $serverCalls = [];

  /**
   * Constructs a CheckBuilder.
   *
   * @param string $id
   *   The ID of the check, unique within its integration.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of the check on the report page.
   */
  public function __construct(
    protected readonly string $id,
    protected readonly string|TranslatableMarkup $label,
  ) {
    IntegrationBuilder::assertValidId($id, 'check');
  }

  /**
   * Sets the text under the label.
   */
  public function description(string|TranslatableMarkup $description): self {
    $this->description = $description;

    return $this;
  }

  /**
   * Adds a server step. Steps run in the order they are added.
   *
   * @throws \InvalidArgumentException
   *   When the step ID is invalid or already used in this check.
   * @throws \LogicException
   *   When the check is a browser check.
   */
  public function step(StepInterface $step): self {
    if ($this->script !== NULL) {
      throw new \LogicException(sprintf('Check "%s" runs in the browser, so its script reports its steps.', $this->id));
    }

    $id = $step->id();
    IntegrationBuilder::assertValidId($id, 'step');

    if (isset($this->steps[$id])) {
      throw new \InvalidArgumentException(sprintf('Check "%s" already has a step with ID "%s".', $this->id, $id));
    }

    $this->steps[$id] = $step;

    return $this;
  }

  /**
   * Makes the check a browser check that runs a script.
   *
   * The script runs in a sandboxed frame of the report page, without the
   * viewer's session, and reports its steps with IntegrationReport.step().
   *
   * @param string $script
   *   The URL of the script: absolute, or a path that starts with '/'.
   *
   * @throws \InvalidArgumentException
   *   When the URL is neither absolute nor a path that starts with '/'.
   * @throws \LogicException
   *   When the check already has server steps.
   */
  public function browser(string $script): self {
    if ($this->steps !== []) {
      throw new \LogicException(sprintf('Check "%s" has server steps, so it can\'t run in the browser.', $this->id));
    }

    if (preg_match('#^(https?://|/[^/])#', $script) !== 1) {
      throw new \InvalidArgumentException(sprintf('The browser script of check "%s" must be an http or https URL or a path that starts with "/".', $this->id));
    }

    $this->script = $script;

    return $this;
  }

  /**
   * Sets what the browser frame loads before the script.
   *
   * @throws \LogicException
   *   When the check is not a browser check.
   */
  public function page(BrowserPage $page): self {
    $this->assertBrowser('page()');
    $this->page = $page;

    return $this;
  }

  /**
   * Sets the values that the browser script reads as IntegrationReport.data.
   *
   * @throws \LogicException
   *   When the check is not a browser check.
   */
  public function data(\JsonSerializable $data): self {
    $this->assertBrowser('data()');
    $this->data = $data;

    return $this;
  }

  /**
   * Adds a server call that the browser script can ask the site to run.
   *
   * @param string $name
   *   The name the script uses: lowercase letters, digits and underscores.
   * @param \Closure(\Drupal\integration_report\ServerCall\ServerCallRequest): \Drupal\integration_report\ServerCall\ServerCallResponse $handler
   *   The handler, which runs as the viewer of the report page.
   *
   * @throws \InvalidArgumentException
   *   When the name is invalid or already used in this check.
   * @throws \LogicException
   *   When the check is not a browser check.
   */
  public function serverCall(string $name, \Closure $handler): self {
    $this->assertBrowser('serverCall()');
    IntegrationBuilder::assertValidId($name, 'server call');

    if (isset($this->serverCalls[$name])) {
      throw new \InvalidArgumentException(sprintf('Check "%s" already has a server call named "%s".', $this->id, $name));
    }

    $this->serverCalls[$name] = $handler;

    return $this;
  }

  /**
   * Sets the time from which a passing check counts as slow.
   *
   * @param int $milliseconds
   *   The time in milliseconds, at least 1.
   *
   * @throws \InvalidArgumentException
   *   When the time is less than 1.
   */
  public function slowAfter(int $milliseconds): self {
    if ($milliseconds < 1) {
      throw new \InvalidArgumentException(sprintf('The slow threshold of check "%s" must be at least 1 millisecond.', $this->id));
    }

    $this->slowAfter = $milliseconds;

    return $this;
  }

  /**
   * Sets whether the check is available in this environment.
   *
   * The report page leaves out a check without access, and its URLs return
   * 403.
   */
  public function access(bool $access): self {
    $this->access = $access;

    return $this;
  }

  /**
   * Sets when the check runs: on page load, on the schedule, or both.
   *
   * A schedule-only check shows its last scheduled result on the report page
   * and runs there only on "Run again". Scheduled runs and the settings form
   * leave out a page-only check.
   */
  public function runOn(RunOn $run_on): self {
    $this->runOn = $run_on;

    return $this;
  }

  /**
   * Returns the check.
   *
   * @throws \LogicException
   *   When the check has neither server steps nor a browser script, or when a
   *   browser check runs only on the schedule.
   */
  public function build(): CheckDefinition {
    if ($this->script !== NULL) {
      if (!$this->runOn->onPage()) {
        throw new \LogicException(sprintf('Check "%s" runs in the browser, so it can\'t run only on the schedule.', $this->id));
      }

      $browser = new BrowserDefinition($this->script, $this->page, $this->data, $this->serverCalls);

      return new CheckDefinition($this->id, $this->label, $this->description, [], $this->slowAfter, $this->access, $browser, $this->runOn);
    }

    if ($this->steps === []) {
      throw new \LogicException(sprintf('Check "%s" has no steps.', $this->id));
    }

    return new CheckDefinition($this->id, $this->label, $this->description, array_values($this->steps), $this->slowAfter, $this->access, NULL, $this->runOn);
  }

  /**
   * Throws when the check is not a browser check.
   *
   * @param string $method
   *   The builder method, for the exception message.
   *
   * @throws \LogicException
   *   When browser() was not called before.
   */
  protected function assertBrowser(string $method): void {
    if ($this->script === NULL) {
      throw new \LogicException(sprintf('Call browser() on check "%s" before %s.', $this->id, $method));
    }
  }

}
