<?php

declare(strict_types=1);

namespace Drupal\integration_report\Notification;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\integration_report\Result\CheckResult;
use Drupal\integration_report\Result\IntegrationResult;
use Drupal\integration_report\Result\StepResult;

/**
 * Emails a notification to the recipients in the settings.
 *
 * Each recipient gets their own email. The body lists the checks that started
 * failing, the checks that recovered and, with the digest, the checks that
 * are still failing. hook_mail() copies the subject and the body from the
 * parameters.
 */
class EmailNotifier implements NotifierInterface {

  use StringTranslationTrait;

  /**
   * The mail key that hook_mail() receives.
   */
  const string MAIL_KEY = 'notification';

  /**
   * Constructs an EmailNotifier.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, for the recipients and the site name.
   * @param \Drupal\Core\Mail\MailManagerInterface $mailManager
   *   The mail manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager, for the language of the email.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected MailManagerInterface $mailManager,
    protected LanguageManagerInterface $languageManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function notify(Notification $notification): void {
    $recipients = $this->recipients();

    if ($recipients === [] || $notification->changes === []) {
      return;
    }

    $langcode = $this->languageManager->getDefaultLanguage()->getId();
    $params = [
      'subject' => $this->buildSubject($notification, $langcode),
      'body' => $this->buildBody($notification, $langcode),
    ];

    foreach ($recipients as $recipient) {
      $this->mailManager->mail('integration_report', static::MAIL_KEY, $recipient, $langcode, $params);
    }
  }

  /**
   * Returns the recipients from the settings, without duplicates.
   *
   * @return list<string>
   *   The email addresses.
   */
  protected function recipients(): array {
    $recipients = $this->configFactory->get('integration_report.settings')->get('recipients');

    if (!is_array($recipients)) {
      return [];
    }

    return array_values(array_unique(array_filter($recipients, static fn(mixed $recipient): bool => is_string($recipient) && trim($recipient) !== '')));
  }

  /**
   * Builds the subject, as plain text.
   *
   * @param \Drupal\integration_report\Notification\Notification $notification
   *   The notification.
   * @param string $langcode
   *   The language of the email.
   */
  protected function buildSubject(Notification $notification, string $langcode): string {
    $failed = count($notification->changesOf(StatusChange::Failed));
    $recovered = count($notification->changesOf(StatusChange::Recovered));
    $args = ['@site' => $this->siteName(), '@failed' => $failed, '@recovered' => $recovered];
    $options = ['langcode' => $langcode];

    if ($failed > 0 && $recovered > 0) {
      $subject = $this->t('@site: integration checks changed status (@failed started failing, @recovered recovered)', $args, $options);
    }
    elseif ($failed > 0) {
      $subject = $this->formatPlural($failed, '@site: 1 integration check started failing', '@site: @count integration checks started failing', $args, $options);
    }
    else {
      $subject = $this->formatPlural($recovered, '@site: 1 integration check recovered', '@site: @count integration checks recovered', $args, $options);
    }

    return PlainTextOutput::renderFromHtml((string) $subject);
  }

  /**
   * Builds the body: 1 paragraph per section.
   *
   * @param \Drupal\integration_report\Notification\Notification $notification
   *   The notification.
   * @param string $langcode
   *   The language of the email.
   *
   * @return list<\Drupal\Component\Render\MarkupInterface>
   *   The paragraphs, as HTML that the mail system converts to text.
   */
  protected function buildBody(Notification $notification, string $langcode): array {
    $options = ['langcode' => $langcode];
    $body = [$this->t('Scheduled integration checks on @site changed status.', ['@site' => $this->siteName()], $options)];

    $failed = array_map(fn(CheckChange $change): MarkupInterface => $this->buildCheckLine($change->integration, $change->check, $langcode), $notification->changesOf(StatusChange::Failed));
    $recovered = array_map(fn(CheckChange $change): MarkupInterface => $this->buildCheckLine($change->integration, $change->check, $langcode), $notification->changesOf(StatusChange::Recovered));
    $still_failing = [];

    foreach ($notification->stillFailing() as $reported) {
      $still_failing[] = $this->buildCheckLine($reported->integration, $reported->check, $langcode);
    }

    $sections = [
      [$this->t('Started failing:', [], $options), $failed],
      [$this->t('Recovered:', [], $options), $recovered],
      [$this->t('Still failing:', [], $options), $still_failing],
    ];

    foreach ($sections as [$heading, $lines]) {
      if ($lines !== []) {
        $body[] = $this->buildSection($heading, $lines);
      }
    }

    $url = Url::fromRoute('integration_report.overview', [], ['absolute' => TRUE])->toString();
    $body[] = $this->t('Integration report: @url', ['@url' => $url], $options);

    return $body;
  }

  /**
   * Builds a section: a heading and a list of lines.
   *
   * @param \Drupal\Component\Render\MarkupInterface $heading
   *   The heading.
   * @param list<\Drupal\Component\Render\MarkupInterface> $lines
   *   The lines, each already escaped.
   */
  protected function buildSection(MarkupInterface $heading, array $lines): MarkupInterface {
    // The items hold escaped lines, so they pass to the template as markup.
    $items = Markup::create(implode('', array_map(static fn(MarkupInterface $line): string => '<li>' . $line . '</li>', $lines)));

    return new FormattableMarkup('<p>@heading</p><ul>@items</ul>', ['@heading' => $heading, '@items' => $items]);
  }

  /**
   * Builds the line of a check, with the failed step and its message.
   *
   * @param \Drupal\integration_report\Result\IntegrationResult $integration
   *   The result of the integration.
   * @param \Drupal\integration_report\Result\CheckResult $check
   *   The result of the check.
   * @param string $langcode
   *   The language of the email.
   */
  protected function buildCheckLine(IntegrationResult $integration, CheckResult $check, string $langcode): MarkupInterface {
    $args = ['@integration' => $integration->label, '@check' => $check->label];
    $options = ['langcode' => $langcode];
    $failed_step = $check->failedStep();

    if (!$failed_step instanceof StepResult) {
      return $this->t('@integration: @check', $args, $options);
    }

    $args['@step'] = $failed_step->stepLabel;
    // The message can hold text from the service. Line breaks in it would add
    // lines that look like entries of other checks.
    $message = trim((string) preg_replace('/[\x00-\x1F\x7F\x{80}-\x{9F}\x{2028}\x{2029}]+/u', ' ', mb_scrub($failed_step->shortMessage())));

    if ($message === '') {
      return $this->t('@integration: @check. Failed step: @step.', $args, $options);
    }

    return $this->t('@integration: @check. Failed step: @step. @message', $args + ['@message' => $message], $options);
  }

  /**
   * Returns the site name.
   */
  protected function siteName(): string {
    $name = $this->configFactory->get('system.site')->get('name');

    return is_string($name) ? $name : '';
  }

}
