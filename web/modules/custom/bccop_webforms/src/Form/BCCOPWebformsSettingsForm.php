<?php

namespace Drupal\bccop_webforms\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;

class BCCOPWebformsSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'bccop_webforms_settings';
  }


  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {

    $form = parent::buildForm($form, $form_state);
    
    // Default settings.
    $config = $this->config('bccop_webforms.settings');

    $form['#tree'] = TRUE;

    $form['bccop_active_year'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Registration / Renewal Active Year'),
      '#default_value' => $config->get('bccop_webforms.bccop_active_year'),
    ];

    $form['bccop_available_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Forms Availability Date'),
      '#default_value' => $config->get('bccop_webforms.bccop_available_date'),
    ];

    $form['bccop_emails'] = array(
      '#type' => 'details',
      '#title' => $this->t('BCCOP Email Addresses'),
      '#collapsed' => TRUE,
    );

    $form['bccop_emails']['bccop_notification_email'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Forms Notification Email Address'),
      '#description' => $this->t('Will receive notifications whenever forms packages are submitted'),
      '#default_value' => $config->get('bccop_webforms.bccop_emails.bccop_notification_email'),
    );

    $form['bccop_emails']['bccop_admin_email'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Admin Assistant Email Address'),
      '#description' => $this->t('Used for Administrative Assistant link on About BCCOP page'),
      '#default_value' => $config->get('bccop_webforms.bccop_emails.bccop_admin_email'),
    );

    $form['bccop_emails']['bccop_verna_email'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Verna\'s Email Address'),
      '#description' => $this->t('Used for Verna\'s email link on About BCCOP page'),
      '#default_value' => $config->get('bccop_webforms.bccop_emails.bccop_verna_email'),
    );

    $form['bccop_profiles'] = [
      '#type' => 'details',
      '#title' => $this->t('BCCOP Member Pages'),
      '#collapsed' => TRUE,
    ];

    // Gather the number of links in the form already.
    if ($form_state->get('num_links')) {
      $num_links = $form_state->get('num_links');
    } else {
      $links = $config->get('bccop_webforms.bccop_profiles.links');
      if (is_array($links)) {
        $num_links = ((count($links))-1 === 0) ? 1 : (count($links))-1;
      } else {
        $num_links = 1;
      }
      $links_field = $form_state->set('num_links', $num_links);
    }

    $form['bccop_profiles']['links'] = [
      '#type' => 'details',
      '#title' => $this->t('Links for BCCOP Member Pages'),
      '#prefix' => '<div id="links-wrapper">',
      '#suffix' => '</div>',
      '#collapsed' => TRUE,      
    ];

    for ($i = 0; $i < $num_links; $i++) {

      $form['bccop_profiles']['links'][$i] = [
        '#type' => 'fieldset'
      ];

      $form['bccop_profiles']['links'][$i]['url'] = [
        '#type' => 'textfield',
        '#title' => $this->t('URL for Link'),
        '#default_value' =>$config->get('bccop_webforms.bccop_profiles.links.' . $i . '.url'),
        '#description' => $this->t('If link on BCCOP website, start with a "/" and do not include <em>https://pacscertifiedorganic.ca</em>'),
      ];

      $form['bccop_profiles']['links'][$i]['text'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Text for Button'),
        '#default_value' =>$config->get('bccop_webforms.bccop_profiles.links.' . $i . '.text'),
      ];

      $form['bccop_profiles']['links'][$i]['tooltip'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Tooltip for Button'),
        '#description' => $this->t('Appears as popup when button is hovered'),
        '#default_value' =>$config->get('bccop_webforms.bccop_profiles.links.' . $i . '.tooltip'),
      ];
    }


    $form['bccop_profiles']['links']['actions'] = [
      '#type' => 'actions',
    ];
    $form['bccop_profiles']['links']['actions']['add_link'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add one more'),
      '#submit' => ['::addOne'],
      '#ajax' => [
        'callback' => '::addmoreCallback',
        'wrapper' => 'links-wrapper',
      ],
    ];

    // If there is more than one name, add the remove button.
    if ($num_links > 1) {
      $form['bccop_profiles']['links']['actions']['remove_link'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove one'),
        '#submit' => ['::removeCallback'],
        '#ajax' => [
          'callback' => '::addmoreCallback',
          'wrapper' => 'links-wrapper',
        ],
      ];
    }

    $form['bccop_social_media'] = array(
      '#type' => 'details',
      '#title' => $this->t('Social Media'),
      '#collapsed' => TRUE,      
    );

    $form['bccop_social_media']['bccop_facebook'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Facebook'),
      '#default_value' => $config->get('bccop_webforms.bccop_social_media.bccop_facebook'),
    );

    $form['bccop_social_media']['bccop_instagram'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Instagram'),
      '#default_value' => $config->get('bccop_webforms.bccop_social_media.bccop_instagram'),
    );

    $form['bccop_certified_status'] = array(
      '#type' => 'details',
      '#title' => $this->t('Certified Status Legend'),
      '#collapsed' => TRUE,      
    );

    $form['bccop_certified_status']['cor_certified'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('COR Certified'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.cor_certified.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_certified_status.cor_certified.value'),
    );

    $form['bccop_certified_status']['transitional'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Transitional'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.transitional.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.transitional.value'),
    );

    $form['bccop_certified_status']['bccop_low_risk'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('BCCOP Low Risk'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.bccop_low_risk.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.bccop_low_risk.value'),
    );

    $form['bccop_certified_status']['attestation_of_compliance'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Attestation of Compliance'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.attestation_of_compliance.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.attestation_of_compliance.value'),
    );

    $form['bccop_certified_status']['bccop_low_risk'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('BCCOP Low Risk'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.bccop_low_risk.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.bccop_low_risk.value'),
    );

    $form['bccop_certified_status']['bccop'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Certified BCCOP'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.bccop.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.bccop.value'),
    );

    $form['bccop_certified_status']['compliant_health'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('BCCOP Compliant Natural Health Product'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.compliant_health.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.compliant_health.value'),
    );

    $form['bccop_certified_status']['pending_inspection'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Certificate Pending Final Product Inspection'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.pending_inspection.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.pending_inspection.value'),
    );

    $form['bccop_certified_status']['pending'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Pending'),
      '#format' => $config->get('bccop_webforms.bccop_certified_status.pending.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.pending.value'),
    );

    $form['bccop_certified_status']['bccop_inactive'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Inactive'),	
      '#format' => $config->get('bccop_webforms.bccop_certified_status.bccop_inactive.format'),
      '#default_value' => $config->get('bccop_webforms.bccop_certified_status.bccop_inactive.value'),
    );

    $form['bccop_takeover_blocks'] = array(
      '#type' => 'details',
      '#title' => $this->t('Takeover Menu Blocks'),
      '#collapsed' => TRUE,
    );

    $form['bccop_takeover_blocks']['first_title'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('First Block Title'),
      '#default_value' => $config->get('bccop_webforms.bccop_takeover_blocks.first_title'),
    );

    $form['bccop_takeover_blocks']['first'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('First Block Text'),
      '#format' => $config->get('bccop_webforms.bccop_takeover_blocks.first.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_takeover_blocks.first.value'),
    );

    $form['bccop_takeover_blocks']['second_title'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Second Block Title'),
      '#default_value' => $config->get('bccop_webforms.bccop_takeover_blocks.second_title'),
    );

    $form['bccop_takeover_blocks']['second'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Second Block Text'),
      '#format' => $config->get('bccop_webforms.bccop_takeover_blocks.second.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_takeover_blocks.second.value'),
    );

    $form['bccop_takeover_blocks']['third_title'] = array(
      '#type' => 'textfield',
      '#title' => $this->t('Third Block Title'),
      '#default_value' => $config->get('bccop_webforms.bccop_takeover_blocks.third_title'),
    );

    $form['bccop_takeover_blocks']['third'] = array(
      '#type' => 'text_format',
      '#title' => $this->t('Third Block Text'),
      '#format' => $config->get('bccop_webforms.bccop_takeover_blocks.third.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_takeover_blocks.third.value'),
    );

    $form['bccop_form_packages'] = [
      '#type' => 'details',
      '#title' => $this->t('Member Form Packages'),
      '#collapsed' => TRUE,
    ];
    
    $form['bccop_form_packages']['preview_message'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Form Preview Message'),
      '#description' => $this->t('Message that appears when operators are on the PREVIEW step of submitting a form.'),
      '#format' => $config->get('bccop_webforms.bccop_form_packages.preview_message.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_form_packages.preview_message.value'),
    ];

    $form['bccop_form_packages']['confirmation_subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Confirmation Email Subject'),
      '#default_value' => $config->get('bccop_webforms.bccop_form_packages.confirmation_subject'),
    ];

    $form['bccop_form_packages']['confirmation_email'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Confirmation Email Body'),
      '#description' => $this->t('Use <em>[link]</em> to display the link to a member\'s forms package.'),
      '#format' => $config->get('bccop_webforms.bccop_form_packages.confirmation_email.format'),
      '#default_value' =>$config->get('bccop_webforms.bccop_form_packages.confirmation_email.value'),
    ];

    $form['bccop_form_packages']['steps'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Forms Access Page Steps'),
    ];

    for ($i=1; $i<=7; $i++) {
      $form['bccop_form_packages']['steps'][$i] = [
        'heading' => [
          '#type' => 'textfield',
          '#title' => $this->t('Step @step Heading', ['@step' => $i]),
          '#default_value' => $config->get('bccop_webforms.bccop_form_packages.steps.' . $i . '.heading'),
        ],
        'description' => [
          '#type' => 'text_format',
          '#title' => $this->t('Step @step Text', ['@step' => $i]),
          '#format' => $config->get('bccop_webforms.bccop_form_packages.steps.' . $i . '.description.format'),
          '#default_value' => $config->get('bccop_webforms.bccop_form_packages.steps.' . $i . '.description.value'),
        ],
      ];
    }

    $form['reviewers'] = [
      '#type' => 'details',
      '#title' => $this->t('Reviewer Features'),
      '#collapsed' => TRUE,
    ];

    $form['reviewers']['compare_messages'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Response Comparison Messages'),

      'same' => [
        '#type' => 'text_format',
        '#title' => $this->t('Message if same response'),
        '#format' => 'full_html',
        '#default_value' => $config->get('bccop_webforms.reviewers.compare_messages.same.value'),
      ],

      'different' => [
        '#type' => 'text_format',
        '#title' => $this->t('Message if different response'),
        '#format' => 'full_html',
        '#default_value' => $config->get('bccop_webforms.reviewers.compare_messages.different.value'),
      ],
    ];

    $form['reviewers']['compare_icons'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Response Comparison Icons'),
      '#description' => $this->t('Use <a href="https://fa2png.app/" target="_blank">this service to convert FontAwesome icons to PNG files</a>. Use a width of 20px.'),

      'same' => [
        '#type' => 'managed_file',
        '#title' => $this->t('Icon if same response'),
        '#upload_location' => 'public://reviewers/',
        '#upload_validators' => [
          'file_validate_is_image' => [],
          'file_validate_extensions' => ['png jpg jpeg'],
          'file_validate_size' => [25600000]
        ],
        '#multiple' => FALSE,
        '#default_value' => $config->get('bccop_webforms.reviewers.compare_icons.same'),
      ],

      'different' => [
        '#type' => 'managed_file',
        '#title' => $this->t('Icon if different response'),
        '#upload_location' => 'public://reviewers/',
        '#upload_validators' => [
          'file_validate_is_image' => [],
          'file_validate_extensions' => ['png jpg jpeg'],
          'file_validate_size' => [25600000]
        ],
        '#multiple' => FALSE,
        '#default_value' => $config->get('bccop_webforms.reviewers.compare_icons.different'),
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'bccop_webforms.settings',
    ];
  }

  /**
   * Callback for both ajax-enabled buttons.
   *
   * Selects and returns the fieldset with the names in it.
   */
  public function addmoreCallback(array &$form, FormStateInterface $form_state) {
    return $form['bccop_profiles']['links'];
  }

  /**
   * Submit handler for the "add-one-more" button.
   *
   * Increments the max counter and causes a rebuild.
   */
  public function addOne(array &$form, FormStateInterface $form_state) {
    $link_field = $form_state->get('num_links');
    $add_button = $link_field + 1;
    $form_state->set('num_links', $add_button);

    $form_state->setRebuild();
  }

  /**
   * Submit handler for the "remove one" button.
   *
   * Decrements the max counter and causes a form rebuild.
   */
  public function removeCallback(array &$form, FormStateInterface $form_state) {
    $links_field = $form_state->get('num_links');
    if ($links_field > 1) {
      $remove_button = $links_field - 1;
      $form_state->set('num_links', $remove_button);
    }

    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {

    $config = $this->config('bccop_webforms.settings');

    $config->set('bccop_webforms.bccop_active_year', $form_state->getValue('bccop_active_year'));
    $config->set('bccop_webforms.bccop_available_date', $form_state->getValue('bccop_available_date'));

    $config->set('bccop_webforms.bccop_emails', $form_state->getValue('bccop_emails'));   

    if ($form_state->getValue('bccop_profiles') != NULL) {
      $config->set('bccop_webforms.bccop_profiles', $form_state->getValue('bccop_profiles'));   
      $profile_links = $form_state->getValue(['bccop_profiles']);

      $num_links = count($profile_links)-1; //actions will add one to count
      $form_state->set('num_links', $num_links);
    }

    $config->set('bccop_webforms.bccop_social_media', $form_state->getValue('bccop_social_media'));

    $config->set('bccop_webforms.bccop_forms', $form_state->getValue('bccop_forms'));

    $config->set('bccop_webforms.bccop_certified_status', $form_state->getValue('bccop_certified_status'));

    $config->set('bccop_webforms.bccop_takeover_blocks', $form_state->getValue('bccop_takeover_blocks'));

    $config->set('bccop_webforms.bccop_form_packages', $form_state->getValue('bccop_form_packages'));

    $config->set('bccop_webforms.reviewers', $form_state->getValue('reviewers'));

    $config->save();

    // save images to db
    $reviewers = $form_state->getValue('reviewers');
    $images = [
      isset($reviewers['compare_icons']['same'][0]) ? $reviewers['compare_icons']['same'][0] : NULL,
      isset($reviewers['compare_icons']['different'][0]) ? $reviewers['compare_icons']['different'][0] : NULL,
    ];

    foreach ($images as $image) {
      if (!empty($image)) {

        $file = File::load($image);
        if (!empty($file)) {
          $file->setPermanent();
          $file->save();
          $file_usage = \Drupal::service('file.usage'); 
          $file_usage->add($file, 'bccop_webforms', 'reviewers', \Drupal::currentUser()->id());
        }
      }
    }

    return parent::submitForm($form, $form_state);
  }

	/**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {

  }

}
