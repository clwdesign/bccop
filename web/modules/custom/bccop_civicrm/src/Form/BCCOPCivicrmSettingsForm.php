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
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#title' => $this->t('Dashboard'),
    ];

    $form['dashboard']['edit_certificates_buttons_heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading for certificates and invoices section'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.edit_certificates_buttons_heading',
      '#maxlength' => 128,
    ];

    $form['dashboard']['edit_profile_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('User profile button text'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.edit_profile_button_text',
      '#maxlength' => 128,
    ];

   $form['dashboard']['edit_organization_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization profile button text'),
      '#description' => $this->t('Leave empty to use "Edit your profile".'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.edit_organization_button_text',
      '#maxlength' => 128,
    ];

    $form['icons'] = [
      '#type' => 'details',
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#title' => $this->t('Icons'),
    ];

    $form['icons']['certificates_icon'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Certificates icon'),
      '#description' => $this->t('Font Awesome icon name without the "fa-" prefix, e.g. <em>building</em>.'),
      '#config_target' => 'bccop_civicrm.settings:icons.certificates_icon',
      '#maxlength' => 255,
    ];

    $form['icons']['organization_icon'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization icon'),
      '#description' => $this->t('Font Awesome icon name without the "fa-" prefix, e.g. <em>building</em>.'),
      '#config_target' => 'bccop_civicrm.settings:icons.organization_icon',
      '#maxlength' => 255,
    ];

    $form['icons']['profile_icon'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Profile icon'),
      '#config_target' => 'bccop_civicrm.settings:icons.profile_icon',
      '#maxlength' => 255,
    ];

    return parent::buildForm($form, $form_state);
  }

}
