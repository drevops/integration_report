<?php

declare(strict_types=1);

namespace Drupal\integration_report\Form;

use Drupal\Component\Utility\EmailValidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\integration_report\Definition\CheckDefinition;
use Drupal\integration_report\IntegrationInterface;
use Drupal\integration_report\IntegrationPluginManagerInterface;
use Drupal\integration_report\Schedule\ScheduledRunner;

/**
 * Edits the settings of scheduled runs and their notifications.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * The name of the settings config object.
   */
  const string CONFIG_NAME = 'integration_report.settings';

  /**
   * The intervals that the form offers, in seconds. 0 turns runs off.
   */
  const array INTERVALS = [0, 900, 1800, 3600, 10800, 21600, 43200, 86400, 604800];

  /**
   * The value of the 'include_mode' element that runs every check.
   */
  const string INCLUDE_ALL = 'all';

  /**
   * The value of the 'include_mode' element that runs the selected checks.
   */
  const string INCLUDE_SELECTED = 'selected';

  /**
   * Constructs the form. FormBase::create() autowires it.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   * @param \Drupal\integration_report\IntegrationPluginManagerInterface $integrationManager
   *   The integration plugin manager.
   * @param \Drupal\Component\Utility\EmailValidatorInterface $emailValidator
   *   The email validator.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter, for the interval options.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected IntegrationPluginManagerInterface $integrationManager,
    protected EmailValidatorInterface $emailValidator,
    protected DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'integration_report_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [static::CONFIG_NAME];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(static::CONFIG_NAME);
    $interval = $config->get('interval');
    $interval = is_int($interval) && $interval > 0 ? $interval : 0;
    $include = $this->includedIds();
    $step_timeout = $config->get('step_timeout');
    $recipients = $config->get('recipients');

    $form['schedule'] = [
      '#type' => 'details',
      '#title' => $this->t('Scheduled runs'),
      '#open' => TRUE,
      '#description' => $this->t('Cron runs the server steps of the selected checks and stores their results. Browser checks and page-only checks run only on the report page. The report page runs a schedule-only check only on <em>Run again</em>, so leaving one out stops it running on its own.'),
    ];

    $form['schedule']['interval'] = [
      '#type' => 'select',
      '#title' => $this->t('Run the checks every'),
      '#options' => $this->intervalOptions($interval),
      '#default_value' => $interval,
      '#description' => $this->t('Cron must run at least this often.'),
    ];

    $form['schedule']['include_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Checks to run'),
      '#options' => [
        static::INCLUDE_ALL => $this->t('All checks'),
        static::INCLUDE_SELECTED => $this->t('Only the selected integrations and checks'),
      ],
      '#default_value' => $include === [] ? static::INCLUDE_ALL : static::INCLUDE_SELECTED,
    ];

    $form['schedule']['include'] = [
      '#type' => 'container',
      '#tree' => TRUE,
      '#states' => [
        'visible' => [
          ':input[name="include_mode"]' => ['value' => static::INCLUDE_SELECTED],
        ],
      ],
    ];

    $include_options = $this->includeOptions();

    if ($include_options === []) {
      $form['schedule']['include']['empty'] = [
        '#markup' => $this->t('No integrations found.'),
      ];
    }

    foreach ($include_options as $integration_id => $options) {
      $form['schedule']['include'][$integration_id] = [
        '#type' => 'checkboxes',
        '#title' => $options[$integration_id],
        '#options' => [$integration_id => $this->t('All checks')] + $options,
        '#default_value' => array_values(array_intersect($include, array_map(strval(...), array_keys($options)))),
      ];
    }

    $form['schedule']['step_timeout'] = [
      '#type' => 'number',
      '#title' => $this->t('Step time limit'),
      '#min' => 1,
      '#required' => TRUE,
      '#field_suffix' => $this->t('seconds'),
      '#default_value' => is_int($step_timeout) && $step_timeout > 0 ? $step_timeout : ScheduledRunner::DEFAULT_STEP_TIMEOUT,
      '#description' => $this->t('The longest that an HTTP request of a step can take in a scheduled run.'),
    ];

    $form['notifications'] = [
      '#type' => 'details',
      '#title' => $this->t('Notifications'),
      '#open' => TRUE,
      '#description' => $this->t('A notification goes out when a check starts failing or recovers. Each recipient sees which checks fail and why, so list only people who may see the report page.'),
    ];

    $form['notifications']['recipients'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Recipients'),
      '#rows' => 3,
      '#default_value' => is_array($recipients) ? implode("\n", array_filter($recipients, is_string(...))) : '',
      '#description' => $this->t('1 email address per line. Leave empty to send no emails.'),
    ];

    $form['notifications']['digest'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('List every check that is still failing'),
      '#default_value' => $config->get('digest') === TRUE,
      '#description' => $this->t('Without this, a notification lists only the checks that changed.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $recipients = $this->parseRecipients((string) $form_state->getValue('recipients'));
    $invalid = array_filter($recipients, fn(string $recipient): bool => !$this->emailValidator->isValid($recipient));

    if ($invalid !== []) {
      $form_state->setErrorByName('recipients', $this->t('These are not valid email addresses: %addresses.', ['%addresses' => implode(', ', $invalid)]));
    }

    if ($form_state->getValue('include_mode') === static::INCLUDE_SELECTED && $this->selectedIds($form_state) === [] && $this->unknownIds() === []) {
      $form_state->setErrorByName('include', $this->t('Select at least 1 integration or check, or run all checks.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $include = [];

    // Entries that this site can't show stay, so config shared with other
    // environments keeps their selection.
    if ($form_state->getValue('include_mode') === static::INCLUDE_SELECTED) {
      $include = array_values(array_unique(array_merge($this->selectedIds($form_state), $this->unknownIds())));
    }

    $this->config(static::CONFIG_NAME)
      ->set('interval', (int) $form_state->getValue('interval'))
      ->set('include', $include)
      ->set('step_timeout', (int) $form_state->getValue('step_timeout'))
      ->set('recipients', $this->parseRecipients((string) $form_state->getValue('recipients')))
      ->set('digest', (bool) $form_state->getValue('digest'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * Returns the interval options, with the current interval among them.
   *
   * @param int $current
   *   The current interval in seconds.
   *
   * @return array<int, string|\Stringable>
   *   The labels, keyed by seconds.
   */
  protected function intervalOptions(int $current): array {
    $options = [];

    foreach (array_unique([...static::INTERVALS, $current]) as $seconds) {
      $options[$seconds] = $seconds === 0 ? $this->t('Never (scheduled runs are off)') : $this->dateFormatter->formatInterval($seconds);
    }

    ksort($options);

    return $options;
  }

  /**
   * Returns the options of the include checkboxes of each integration.
   *
   * Lists every integration whatever its access, because the settings apply
   * to every environment. Browser checks and page-only checks are left out,
   * because scheduled runs don't run them. A schedule-only check is marked,
   * because leaving it out stops it running except on demand.
   *
   * @return array<string, array<string, string|\Stringable>>
   *   The labels keyed by integration plugin ID, or by plugin ID and check ID
   *   joined by '/', grouped by integration plugin ID. Each group starts with
   *   the integration's own entry.
   */
  protected function includeOptions(): array {
    $options = [];

    foreach ($this->integrationManager->getIntegrations() as $integration_id => $integration) {
      $integration_id = (string) $integration_id;
      $options[$integration_id] = [$integration_id => $integration->label()];

      foreach ($this->scheduledChecks($integration) as $check) {
        $options[$integration_id][$integration_id . '/' . $check->id] = $check->runOn->onPage() ? $check->label : $this->t('@label (schedule only)', ['@label' => $check->label]);
      }
    }

    return $options;
  }

  /**
   * Returns the checks of an integration that scheduled runs can run.
   *
   * @param \Drupal\integration_report\IntegrationInterface $integration
   *   The integration.
   *
   * @return list<\Drupal\integration_report\Definition\CheckDefinition>
   *   The server checks that run on the schedule, or none when define()
   *   throws.
   */
  protected function scheduledChecks(IntegrationInterface $integration): array {
    try {
      $checks = $integration->getChecks();
    }
    catch (\Throwable) {
      // The report page logs and shows the error, so the form only offers
      // the integration as a whole.
      return [];
    }

    return array_values(array_filter($checks, static fn(CheckDefinition $check): bool => !$check->isBrowser() && $check->runOn->onSchedule()));
  }

  /**
   * Returns the entries that the include checkboxes select.
   *
   * An integration's own entry replaces the entries of its checks.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return list<string>
   *   The integration plugin IDs and '{integration}/{check}' keys.
   */
  protected function selectedIds(FormStateInterface $form_state): array {
    $values = $form_state->getValue('include');
    $selected = [];

    foreach (is_array($values) ? $values : [] as $integration_id => $checkboxes) {
      $ids = is_array($checkboxes) ? array_map(strval(...), array_keys(array_filter($checkboxes))) : [];

      if (in_array((string) $integration_id, $ids, TRUE)) {
        $selected[] = (string) $integration_id;
        continue;
      }

      array_push($selected, ...$ids);
    }

    return $selected;
  }

  /**
   * Returns the saved include entries that the form has no checkbox for.
   *
   * @return list<string>
   *   The entries.
   */
  protected function unknownIds(): array {
    $known = [];

    foreach ($this->includeOptions() as $options) {
      array_push($known, ...array_map(strval(...), array_keys($options)));
    }

    return array_values(array_diff($this->includedIds(), $known));
  }

  /**
   * Returns the saved include entries.
   *
   * @return list<string>
   *   The integration plugin IDs and '{integration}/{check}' keys.
   */
  protected function includedIds(): array {
    $include = $this->config(static::CONFIG_NAME)->get('include');

    return is_array($include) ? array_values(array_filter($include, is_string(...))) : [];
  }

  /**
   * Splits the recipients text into unique addresses.
   *
   * @param string $text
   *   Addresses separated by new lines or commas.
   *
   * @return list<string>
   *   The addresses, in the order they first appear.
   */
  protected function parseRecipients(string $text): array {
    $addresses = array_map(trim(...), preg_split('/[\r\n,]+/', $text) ?: []);

    return array_values(array_unique(array_filter($addresses, static fn(string $address): bool => $address !== '')));
  }

}
