<?php

namespace Drupal\bccop_webforms\Hook;

use Drupal\bccop_certifications\Entity\BCCOPCertification;
use Drupal\bccop_webforms\BCCOPWebformsService;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Form alter hooks for BCCOP webforms.
 */
class FormHooks {

  use StringTranslationTrait;

  protected const MEMBER_CATEGORY = 'Member';

  public function __construct(
    protected AccountInterface $currentUser,
    protected RouteMatchInterface $routeMatch,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected BCCOPWebformsService $bccopWebforms,
  ) {}

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    if ($form_id === 'user_form') {
      $this->alterUserForm($form);
    }

    if (!empty($form['#webform_id'])) {
      $this->alterMemberWebform($form);
    }

    if ($form_id === 'webform_settings_submissions_form') {
      $this->alterWebformSettingsSubmissionsForm($form);
    }
  }

  /**
   * Adds a page title and an admin class to the user edit form.
   */
  protected function alterUserForm(array &$form): void {
    if (array_intersect(['administrator', 'content_editor'], $this->currentUser->getRoles())) {
      $form['#attributes']['class'][] = 'administrator-logged-in';
    }

    $form['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#attributes' => ['class' => 'title'],
      '#value' => $this->t('Edit This Profile'),
      '#weight' => -99999,
    ];
  }

  /**
   * Customises the action buttons on webforms in the Member category.
   */
  protected function alterMemberWebform(array &$form): void {
    /** @var \Drupal\webform\WebformInterface|null $webform */
    $webform = $this->entityTypeManager->getStorage('webform')->load($form['#webform_id']);
    if (!$webform || !in_array(self::MEMBER_CATEGORY, (array) $webform->get('categories'), TRUE)) {
      return;
    }

    $form['actions']['#attributes']['class'][] = 'member-webform-form-actions';

    foreach ($form['actions'] as $key => $action) {
      if (!is_array($action) || ($action['#type'] ?? NULL) !== 'submit') {
        continue;
      }

      switch ($key) {
        case 'draft':
          $form['actions'][$key]['#value'] = $this->t('Save progress');
          $form['actions'][$key]['#attributes']['class'][] = 'btn-outline-blue bccop-loading-trigger';
          $form['actions'][$key]['#attributes']['data-bccop-loading'] = $this->t('SAVING DRAFT...');
          $this->bccopWebforms->attachIcon($form['actions'][$key], 'save');
          $this->bccopWebforms->attachTooltip($form['actions'][$key], $key, $this->t('Click on this button to save everything you have already entered into the form. The forms also save whenever you change pages.'));
          break;

        case 'preview_next':
          $form['actions'][$key]['#attributes']['class'][] = 'btn-lg';
          $form['actions'][$key]['#attributes']['class'][] = 'link-color-white';
          $this->bccopWebforms->attachIcon($form['actions'][$key], 'arrow-right', 'end', ['type' => 'solid']);
          $this->bccopWebforms->attachTooltip($form['actions'][$key], $key, $this->t('Click on this button to review and then submit this form. Your form will not be marked as completed until you have finished this step.'));
          $form['actions'][$key]['#value'] = $this->t('Verify and then Submit');
          break;

        case 'submit':
          $form['actions'][$key]['#attributes']['class'][] = 'btn-lg';
          $form['actions'][$key]['#attributes']['class'][] = 'link-color-white bccop-loading-trigger';
          $form['actions'][$key]['#attributes']['data-bccop-loading'] = $this->t('SUBMITTING FORM...');
          $this->bccopWebforms->attachIcon($form['actions'][$key], 'check-double', 'end', ['type' => 'solid']);
          $this->bccopWebforms->attachTooltip($form['actions'][$key], $key, $this->t('Click on this button to complete this form. It will be considered finished for the purposes of submitting your forms package.'));
          $form['actions'][$key]['#value'] = $this->t('Submit Completed Form');
          break;

        case 'wizard_next':
          $form['actions'][$key]['#attributes']['class'][] = 'link-color-white';
          $form['actions'][$key]['#attributes']['class'][] = 'btn-lg';
          $this->bccopWebforms->attachIcon($form['actions'][$key], 'arrow-right', 'end', ['type' => 'solid']);
          $this->bccopWebforms->attachTooltip($form['actions'][$key], $key, $this->t('Click on this button to move to the next page. Your form progress will also be saved.'));
          $form['actions'][$key]['#value'] = $this->t('NEXT');
          break;

        case 'preview_prev':
        case 'wizard_prev':
          $form['actions'][$key]['#attributes']['class'][] = 'link-color-white';
          $form['actions'][$key]['#attributes']['class'][] = 'btn-lg';
          $this->bccopWebforms->attachIcon($form['actions'][$key], 'arrow-left', 'start', ['type' => 'solid']);
          $this->bccopWebforms->attachTooltip($form['actions'][$key], $key, $this->t('Click on this button to move to the previous page. Your form progress will also be saved.'));
          $form['actions'][$key]['#value'] = $this->t('PREV');
          break;
      }
    }

    // Do not save as draft if the submission is already completed.
    $submission = $this->routeMatch->getParameter('webform_submission');
    $validation = ($submission instanceof WebformSubmissionInterface && $submission->isCompleted())
      ? ['::validateForm']
      : ['::validateForm', '::draft'];

    $form['actions']['bccop_back'] = [
      '#type' => 'submit',
      '#value' => $this->t('Go Back to Forms Access Page'),
      '#weight' => -500,
      '#attributes' => [
        'class' => ['btn', 'btn-outline-blue'],
        'formnovalidate' => 'formnovalidate',
      ],
      '#limit_validation_errors' => [],
      '#validate' => $validation,
      '#submit' => [
        '::submitForm',
        '::save',
        [static::class, 'backSubmit'],
      ],
    ];
    $this->bccopWebforms->attachIcon($form['actions']['bccop_back'], 'arrow-left', 'start', ['type' => 'solid']);
    $this->bccopWebforms->attachTooltip($form['actions']['bccop_back'], 'bccop_back', $this->t('Click on this button to return to your Forms Access page. Your form progress will be saved and you can return later to complete it.'));

    if (isset($form['actions']['submit'])) {
      $form['actions']['submit']['#submit'][] = [static::class, 'webformSubmissionSubmit'];
    }
  }

  /**
   * Collapses the details sections on the webform submissions settings form.
   */
  protected function alterWebformSettingsSubmissionsForm(array &$form): void {
    foreach ($form as $key => $element) {
      if (is_array($element) && ($element['#type'] ?? NULL) === 'details') {
        $form[$key]['#open'] = FALSE;
      }
    }
  }

  /**
   * Form submit callback: redirects Member webform submissions.
   */
  public static function webformSubmissionSubmit(array &$form, FormStateInterface $form_state): void {
    static::redirectToCertification($form_state);
  }

  /**
   * Form submit callback for the "Back" button on Member webforms.
   *
   * The button's earlier handlers (::submitForm, ::save) save the progress.
   */
  public static function backSubmit(array &$form, FormStateInterface $form_state): void {
    static::redirectToCertification($form_state);
  }

  /**
   * Shows the "saved" message and redirects to the user's active
   * certification, or to their profile when they have none.
   */
  protected static function redirectToCertification(FormStateInterface $form_state): void {
    \Drupal::messenger()->addStatus(t('Your form submission was saved. You can return to edit that form later and it will restore its current values.'));
    $certification = BCCOPCertification::loadActiveForOwner((int) \Drupal::currentUser()->id());
    $form_state->setRedirectUrl($certification ? $certification->toUrl() : Url::fromRoute('user.page'));
  }

}
