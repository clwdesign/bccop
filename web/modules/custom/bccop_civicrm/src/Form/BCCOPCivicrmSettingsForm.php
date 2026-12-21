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

    $form['dashboard']['back_dashboard_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Back to dashboard button text'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.back_dashboard_button_text',
      '#maxlength' => 128,
    ];

    $form['dashboard']['certificates_buttons_heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading for certificates and invoices section'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.certificates_buttons_heading',
      '#maxlength' => 128,
    ];

    $form['dashboard']['profile_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('User profile button text'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.profile_button_text',
      '#maxlength' => 128,
    ];

    $form['dashboard']['organization_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization profile button text'),
      '#description' => $this->t('Leave empty to use "Edit your profile".'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.organization_button_text',
      '#maxlength' => 128,
    ];

    $member_profile_message = $this->config('bccop_civicrm.settings')->get('dashboard.member_profile_message') ?? [];
    $form['dashboard']['member_profile_message'] = [
      '#type' => 'text_format',
      '#format' => 'full_html',
      '#title' => $this->t('Verify profile message'),
      '#description' => $this->t('Appears to members who need to verify their member profile.'),
      '#default_value' => $member_profile_message['value'] ?? '',
    ];

    $profile_updated_message = $this->config('bccop_civicrm.settings')->get('dashboard.profile_updated_message') ?? [];
    $form['dashboard']['profile_updated_message'] = [
      '#type' => 'text_format',
      '#format' => 'full_html',
      '#title' => $this->t('Message appears after updating profile'),
      '#default_value' => $profile_updated_message['value'] ?? '',
    ];

    $certification_unavailable_message = $this->config('bccop_civicrm.settings')->get('dashboard.certification_unavailable_message') ?? [];
    $form['dashboard']['certification_unavailable_message'] = [
      '#type' => 'text_format',
      '#format' => 'full_html',
      '#title' => $this->t('Certification unavailable message'),
      '#description' => $this->t('Appears on Forms Access page if an operator\'s forms access is not enabled yet.'),
      '#default_value' => $certification_unavailable_message['value'] ?? '',
    ];

    $form['forms_access'] = [
      '#type' => 'details',
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#title' => $this->t('Forms access page'),
    ];

    $form['forms_access']['subtitle'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subtitle for the Certification page'),
      '#config_target' => 'bccop_civicrm.settings:forms_access.subtitle',
      '#maxlength' => 128,
    ];

    $certification_status_message = $this->config('bccop_civicrm.settings')->get('forms_access.certification_status_message') ?? [];
    $form['forms_access']['certification_status_message'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Certification status message'),
      '#format' => 'full_html',
      '#description' => $this->t('Appears as description for Certification Status field.'),
      '#default_value' => $certification_status_message['value'] ?? '',
    ];

    $submitted_message = $this->config('bccop_civicrm.settings')->get('forms_access.submitted_message') ?? [];
    $form['forms_access']['submitted_message'] = [
      '#type' => 'text_format',
      '#format' => 'full_html',
      '#title' => $this->t('After submission message'),
      '#description' => $this->t('Appears when the Forms Access page is viewed after the package has been submitted.'),
      '#default_value' => $submitted_message['value'] ?? '',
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

    $form['dashboard']['verify_profile_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Verify profile button text'),
      '#description' => $this->t('Appears when members have forms access but need to complete yearly profile verification.'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.verify_profile_button_text',
      '#maxlength' => 128,
    ];

    $form['dashboard']['certification_access_button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Certification access button text'),
      '#description' => $this->t('Sends users to their Certification page, from which they access forms.'),
      '#config_target' => 'bccop_civicrm.settings:dashboard.certification_access_button_text',
      '#maxlength' => 128,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    $this->config('bccop_civicrm.settings')
      ->set('forms_access.certification_status_message', $form_state->getValue('certification_status_message'))
      ->set('forms_access.submitted_message', $form_state->getValue('submitted_message'))
      ->set('dashboard.member_profile_message', $form_state->getValue('member_profile_message'))
      ->set('dashboard.profile_updated_message', $form_state->getValue('profile_updated_message'))
      ->set('dashboard.certification_unavailable_message', $form_state->getValue('certification_unavailable_message'))
      ->save();
  }

}
