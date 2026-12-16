<?php

namespace Drupal\bccop_certifications\Form;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

class BCCOPCertificationsModuleSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'bccop_certifications_module_settings';
  }


  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {

    $form = parent::buildForm($form, $form_state);
    $config = $this->config('bccop_certifications.settings');

    $form['#tree'] = true;

    $form['active_year'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Active certification year'),
      '#description' => $this->t('The year for which active registrations and renewals are open.'),
      '#default_value' => $config->get('active_year'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'bccop_certifications.settings',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('bccop_certifications.settings');

    // cleanValues() drops form_build_id, form_token, form_id, op and button
    // values, so only the form's own fields are saved.
    // 'actions' holds only the Save button (nested because of #tree);
    // cleanValues() removes the button but leaves the empty array behind.
    $form_state->cleanValues()->unsetValue('actions');
    foreach ($form_state->getValues() as $key => $value) {
      $config->set($key, $value);
    }

    $config->save();

    return parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    $year = trim((string) $form_state->getValue('active_year'));
    if (!preg_match('/^\d{4}$/', $year) || (int) $year < 2026) {
      $form_state->setErrorByName('active_year', $this->t('The active certification year must be a four-digit year of 2026 or later, for example 2026.'));
    }
    else {
      // Save the trimmed value, so " 2027 " is stored as "2027".
      $form_state->setValue('active_year', $year);
    }
  }

}