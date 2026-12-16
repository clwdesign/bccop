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

    $values = $form_state->getValues();
    foreach ($values as $key => $value) {
        $config->set($key, $value);
    }

    $config->save();

    return parent::submitForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
  }

}