<?php

namespace Drupal\webformautosave\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionStorageInterface;
use Drupal\webformautosave\AutosaveHelper;

/**
 * Hook implementations for webformautosave.
 */
class WebformautosaveHooks {

  use StringTranslationTrait;

  /**
   * Constructs a new WebformautosaveHooks object.
   *
   * @param \Drupal\webformautosave\AutosaveHelper $autosaveHelper
   *   The autosave helper.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   */
  public function __construct(
    protected AutosaveHelper $autosaveHelper,
    protected AccountInterface $currentUser,
    protected MessengerInterface $messenger,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      // Main module help for the webformautosave module.
      case 'help.page.webformautosave':
        $output = '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('This module enables an auto-save option on webforms that saves whenever an input is changed.') . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_webform_third_party_settings_form_alter().
   */
  #[Hook('webform_third_party_settings_form_alter')]
  public function webformThirdPartySettingsFormAlter(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\webform\WebformInterface $webform */
    $webform = $form_state->getFormObject()->getEntity();

    $form['third_party_settings']['webformautosave'] = [
      '#type' => 'details',
      '#title' => $this->t('Webform auto-save settings'),
      '#open' => TRUE,
    ];
    $form['third_party_settings']['webformautosave']['auto_save'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Automatically save submission drafts when an input changes.'),
      '#default_value' => $webform->getThirdPartySetting('webformautosave', 'auto_save'),
    ];
    $form['third_party_settings']['webformautosave']['auto_save_time'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of milliseconds to wait before triggering the autosave.'),
      '#description' => $this->t('Set to a higher value if optimistic locking is enabled'),
      '#default_value' => !empty($webform->getThirdPartySetting('webformautosave', 'auto_save_time')) ? $webform->getThirdPartySetting('webformautosave', 'auto_save_time') : 5000,
      '#states' => [
        'visible' => [
          [':input[name="third_party_settings[webformautosave][auto_save]"]' => ['checked' => TRUE]],
        ],
      ],
    ];
    $form['third_party_settings']['webformautosave']['optimistic_locking'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use an optimistic locking strategy to prevent multiple users from saving/editing the same submission at the same time.'),
      '#default_value' => $webform->getThirdPartySetting('webformautosave', 'optimistic_locking'),
      '#description' => $this->t('Set the autosave wait time to a higher value if optimistic locking is enabled'),
    ];
    // Recommend purging drafts, since autosave creates a draft for every visit.
    $purge = $webform->getSetting('purge');
    if ($purge !== WebformSubmissionStorageInterface::PURGE_DRAFT && $purge !== WebformSubmissionStorageInterface::PURGE_ALL) {
      $form['third_party_settings']['webformautosave']['purge_warning'] = [
        '#type' => 'webform_message',
        '#message_type' => 'warning',
        '#message_message' => $this->t('Auto-save creates a draft submission for every visit to this webform, and drafts are not being purged. Consider enabling <a href=":href">automatic purging of drafts</a> to keep abandoned drafts from building up.', [
          ':href' => Url::fromRoute('entity.webform.settings_submissions', ['webform' => $webform->id()])->toString(),
        ]),
        // Only auto-save creates a draft on every visit, so the warning does
        // not apply to optimistic locking on its own.
        '#states' => [
          'visible' => [
            ':input[name="third_party_settings[webformautosave][auto_save]"]' => ['checked' => TRUE],
          ],
        ],
      ];
    }
  }

  /**
   * Implements hook_webform_submission_form_alter() for all webforms.
   */
  #[Hook('webform_submission_form_alter')]
  public function webformSubmissionFormAlter(array &$form, FormStateInterface $form_state, $form_id) {
    /** @var \Drupal\webform\WebformSubmissionForm $form_object */
    $form_object = $form_state->getFormObject();
    /** @var \Drupal\webform\WebformSubmissionInterface $webform_submission */
    $webform_submission = $form_object->getEntity();
    $webform = $webform_submission->getWebform();
    // Check to see if autosave is enabled.
    try {
      $autosave_enabled = $this->autosaveHelper->enableAutosave($webform, $webform_submission);
    }
    catch (\Exception $e) {
      $autosave_enabled = FALSE;
    }
    // Get the autosave settings.
    $autosave_time = $webform->getThirdPartySetting('webformautosave', 'auto_save_time');
    $optimistic_locking = $webform->getThirdPartySetting('webformautosave', 'optimistic_locking');

    // Auto create draft if drafts are enabled, and it has not been created yet.
    $draft_enabled = ($webform->getSetting('draft') === WebformInterface::DRAFT_AUTHENTICATED && $this->currentUser->isAuthenticated())
      || $webform->getSetting('draft') === WebformInterface::DRAFT_ALL;

    // Save an initial draft to use.
    if ($webform_submission->isNew() && $autosave_enabled && $draft_enabled) {
      $webform_submission->set('in_draft', TRUE);
      $webform_submission->save();
    }

    // Actions to perform if auto-save is enabled and a submission id exists.
    if ($autosave_enabled && !empty($webform_submission->id())) {
      $unique_id = Html::getUniqueId('webform-autosave-hidden-container');
      // Add a hidden container for our draft submit button.
      $form['webformautosave_hidden_container'] = [
        '#type' => 'container',
        '#weight' => -99,
        // Only process the container and prevent .form-actions from being added
        // which force submit buttons to be rendered in dialogs.
        // @see \Drupal\Core\Render\Element\Actions
        // @see Drupal.behaviors.dialog.prepareDialogButtons
        '#process' => [
          ['\Drupal\Core\Render\Element\Actions', 'processContainer'],
        ],
        '#attributes' => [
          'id' => $unique_id,
          'class' => [
            'visually-hidden',
            'webformautosave-trigger--wrapper',
          ],
        ],
      ];
      // Add a button that triggers a draft submission via ajax.
      $form['webformautosave_hidden_container']['webformautosave_hidden_save_draft'] = [
        '#type' => 'submit',
        '#value' => $this->t('Autosave Trigger'),
        '#validate' => ['::draft'],
        '#submit' => ['::submitForm', '::save'],
        '#attributes' => [
          'formnovalidate' => 'formnovalidate',
          'class' => ['webform-button--draft'],
          'tabindex' => -1,
          'disabled' => 'disabled',
          'data-autosave-trigger' => 'submit',
        ],
        '#ajax' => [
          'wrapper' => $unique_id,
          'callback' => 'webformautosave_ajax_handler',
          'event' => 'click',
        ],
      ];

      // Attach our library and settings to the form.
      $form['#attached']['library'][] = 'webformautosave/webformautosave';
      $form['#attached']['drupalSettings']['webformautosave'] = [
        'forms' => [
          // Build out our settings array.
          $webform->id() => [
            'autosaveTime' => !empty($autosave_time) ? $autosave_time : 5000,
          ],
        ],
      ];
    }
    $form['#attributes']['data-webform-id'] = $webform->id();

    // Add the optimistic locking validation if needed.
    if ($optimistic_locking && !empty($webform_submission->id())) {
      // Set a unique stored timestamp.
      if ($log = $this->autosaveHelper->getCurrentSubmissionLog($webform_submission)) {
        $form_state->set('optimistic_timestamp_' . $webform_submission->getToken(), $log->timestamp);
      }
      $form['#validate'][] = 'webformautosave_optimistic_locking_validate';
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for webform entities.
   *
   * Enables the webform settings that auto-save and optimistic locking need to
   * work. Purge settings are left alone so that enabling auto-save never
   * schedules the deletion of submission data.
   */
  #[Hook('webform_presave')]
  public function webformPresave(WebformInterface $webform) {
    // Get webform auto-save settings.
    $auto_save = $webform->getThirdPartySetting('webformautosave', 'auto_save');
    $optimistic_locking = $webform->getThirdPartySetting('webformautosave', 'optimistic_locking');
    // Webforms created in code may not have a title.
    $name = $webform->label() ?? $webform->id();
    // Optimistic locking compares against the submission log.
    if ($optimistic_locking && !$webform->getSetting('submission_log')) {
      $webform->setSetting('submission_log', 1);
      $this->notifySettingChanged($webform, $this->t('Submission logging has been enabled on %webform because optimistic locking requires it.', [
        '%webform' => $name,
      ]));
    }
    // Auto-save saves submissions as drafts.
    if (($optimistic_locking || $auto_save) && $webform->getSetting('draft') == WebformInterface::DRAFT_NONE) {
      $webform->setSetting('draft', WebformInterface::DRAFT_ALL);
      $this->notifySettingChanged($webform, $this->t('Drafts have been enabled for all users on %webform because auto-save requires them.', [
        '%webform' => $name,
      ]));
    }
  }

  /**
   * Tells the user that a webform setting was changed on their behalf.
   *
   * @param \Drupal\webform\WebformInterface $webform
   *   The webform being saved.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $message
   *   The message to display.
   */
  protected function notifySettingChanged(WebformInterface $webform, $message): void {
    // Skip the message during config imports, where nobody is editing the
    // webform directly.
    if (!$webform->isSyncing()) {
      $this->messenger->addStatus($message);
    }
  }

}
