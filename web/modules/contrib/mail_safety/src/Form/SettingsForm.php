<?php

namespace Drupal\mail_safety\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines a form for the mail safety settings.
 */
class SettingsForm extends ConfigFormBase {
  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * Constructs a SettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The factory for configuration objects.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter service.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    DateFormatterInterface $date_formatter,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
    $this->dateFormatter = $date_formatter;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('date.formatter')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'mail_safety_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['mail_safety.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('mail_safety.settings');

    $form['enabled'] = [
      '#title' => t('Stop outgoing mails'),
      '#type' => 'checkbox',
      '#description' => t('When Mail Safety is enabled it will stop all outgoing emails from being sent and will send them to either the dashboard and/or the defaut mail address instead.'),
      '#default_value' => $config->get('enabled'),
    ];

    $form['send_mail_to_dashboard'] = [
      '#title' => t('Send mail to dashboard'),
      '#type' => 'checkbox',
      '#description' => t('If enabled, all mails will be sent to the dashboard'),
      '#default_value' => $config->get('send_mail_to_dashboard'),
    ];

    $form['send_mail_to_default_mail'] = [
      '#title' => t('Send mail to default mail'),
      '#type' => 'checkbox',
      '#description' => t('If enabled, all mails will be sent to the the default mail address'),
      '#default_value' => $config->get('send_mail_to_default_mail'),
    ];

    $form['default_mail_address'] = [
      '#title' => t('Default mail address'),
      '#type' => 'textfield',
      '#description' => t('The default email address that outgoing e-mails will be rerouted to if enabled.'),
      '#default_value' => $config->get('default_mail_address'),
    ];

    $intervals = [0, 3600, 21600, 43200, 86400, 604800, 2419200, 7776000];
    $period = array_combine($intervals, array_map([$this->dateFormatter, 'formatInterval'], $intervals));
    $period[0] = $this->t('Never');
    $form['log_retention_period'] = [
      '#title' => t('Retention period for logs'),
      '#type' => 'select',
      '#config_target' => 'mail_safety.settings:log_retention_period',
      '#options' => $period,
      '#description' => t('The period for which logs should be kept. Select a value to automatically delete logs after the specified time. If "Never" is selected, logs will be kept indefinitely.'),
      '#default_value' => $config->get('log_retention_period'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('mail_safety.settings')
      ->set('enabled', $form_state->getValue('enabled'))
      ->set('send_mail_to_dashboard', $form_state->getValue('send_mail_to_dashboard'))
      ->set('send_mail_to_default_mail', $form_state->getValue('send_mail_to_default_mail'))
      ->set('log_retention_period', $form_state->getValue('log_retention_period'))
      ->set('default_mail_address', $form_state->getValue('default_mail_address'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
