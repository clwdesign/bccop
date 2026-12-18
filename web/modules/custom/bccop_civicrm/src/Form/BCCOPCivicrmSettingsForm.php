<?php

namespace Drupal\bccop_civicrm\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Settings form for the BCCOP CiviCRM module.
 */
class BCCOPCivicrmSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'bccop_civicrm_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['bccop_civicrm.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['dashboard'] = [
      '#type' => 'details',
      '#title' => $this->t('Dashboard'),
      '#open' => TRUE,
    ];

    $form['dashboard']['edit_organization_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Edit Organization profile button text'),
      '#description' => $this->t('Leave empty to use "Edit your profile".'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.edit_organization_button_text',
      '#maxlength' => 128,
    ];

    $form['icons'] = [
      '#type' => 'details',
      '#title' => $this->t('Icons'),
      '#open' => TRUE,
    ];

    $form['icons']['organization_icon'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization icon'),
      '#config_target' => 'bccop_civicrm.settings:icons.organization_icon',
      '#maxlength' => 255,
    ];

    return parent::buildForm($form, $form_state);
  }

}
