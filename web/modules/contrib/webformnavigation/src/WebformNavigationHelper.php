<?php

namespace Drupal\webformnavigation;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\webform\Plugin\WebformElementManagerInterface;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform_submission_log\WebformSubmissionLogManager;

/**
 * Defines a helper class for the webform navigation module.
 */
class WebformNavigationHelper {

  /**
   * Name of the table where log entries are stored.
   */
  const TABLE = 'webformnavigation_log';

  /**
   * Name of the error operation.
   */
  const ERROR_OPERATION = 'errors';

  /**
   * Name of the page visited operation.
   */
  const PAGE_VISITED_OPERATION = 'page visited';

  /**
   * Name of the navigation handler.
   */
  const HANDLER_ID = 'webform_navigation';

  /**
   * The temp_store key.
   */
  const TEMP_STORE_KEY = 'webformnavigation_errors';

  /**
   * Form state key set on the forms built to validate the submission.
   *
   * Modules can check for it to skip work that is only needed when the form
   * is displayed.
   */
  const VALIDATING = 'webformnavigation_validating';

  /**
   * Form state key listing the pages validated in a single pass.
   *
   * Handlers that only validate the current page can check for it to
   * validate each of the listed pages instead.
   */
  const VALIDATE_PAGES = 'webformnavigation_validate_pages';

  /**
   * The webform submission log manager.
   *
   * @var \Drupal\webform_submission_log\WebformSubmissionLogManager
   */
  protected WebformSubmissionLogManager $webformSubmissionLogManager;

  /**
   * The database service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected Connection $database;

  /**
   * The messenger service.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  protected MessengerInterface $messenger;

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The form builder service.
   *
   * @var \Drupal\Core\Form\FormBuilderInterface
   */
  protected FormBuilderInterface $formBuilder;

  /**
   * The current user account.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected AccountInterface $currentUser;

  /**
   * The private temp store.
   *
   * @var \Drupal\Core\TempStore\PrivateTempStoreFactory
   */
  protected PrivateTempStoreFactory $privateTempStoreFactory;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected TimeInterface $time;

  /**
   * The logged errors of each submission, keyed by submission ID.
   *
   * @var array
   */
  protected array $errorsMemo = [];

  /**
   * The visited pages of each submission, keyed by submission ID and page.
   *
   * @var array
   */
  protected array $visitedPagesMemo = [];

  /**
   * The webform element manager.
   *
   * @var \Drupal\webform\Plugin\WebformElementManagerInterface
   */
  protected WebformElementManagerInterface $elementManager;

  /**
   * Accessible page keys, keyed by submission object.
   *
   * @var \WeakMap|null
   */
  protected ?\WeakMap $accessiblePagesMemo = NULL;

  /**
   * AutosaveHelper constructor.
   *
   * @param \Drupal\webform_submission_log\WebformSubmissionLogManager $webform_submission_log_manager
   *   The webform submission logger service.
   * @param \Drupal\Core\Database\Connection $database
   *   The database service.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager service.
   * @param \Drupal\Core\Form\FormBuilderInterface $form_builder
   *   The form builder service.
   * @param \Drupal\Core\Session\AccountInterface $current_user
   *   The current user.
   * @param \Drupal\Core\TempStore\PrivateTempStoreFactory $private_temp_store
   *   The private temp store.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\webform\Plugin\WebformElementManagerInterface $element_manager
   *   The webform element manager.
   */
  public function __construct(WebformSubmissionLogManager $webform_submission_log_manager, Connection $database, MessengerInterface $messenger, EntityTypeManagerInterface $entity_type_manager, FormBuilderInterface $form_builder, AccountInterface $current_user, PrivateTempStoreFactory $private_temp_store, TimeInterface $time, WebformElementManagerInterface $element_manager) {
    $this->webformSubmissionLogManager = $webform_submission_log_manager;
    $this->database = $database;
    $this->messenger = $messenger;
    $this->entityTypeManager = $entity_type_manager;
    $this->formBuilder = $form_builder;
    $this->currentUser = $current_user;
    $this->privateTempStoreFactory = $private_temp_store;
    $this->time = $time;
    $this->elementManager = $element_manager;
  }

  /**
   * Gets the current submission page.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   *
   * @return string|false
   *   The current submission page ID, or FALSE if the submission has no
   *   accessible pages.
   */
  public function getCurrentPage(WebformSubmissionInterface $webform_submission) {
    $current_page = $webform_submission->getCurrentPage();
    if (!empty($current_page)) {
      return $current_page;
    }
    // Return the first accessible page if no current page is set.
    $accessible_pages = $this->getAccessiblePageKeys($webform_submission);
    return reset($accessible_pages);
  }

  /**
   * Has visited page.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param string $page
   *   The page we're checking.
   *
   * @return bool
   *   TRUE if the user has previously visited the page.
   */
  public function hasVisitedPage(WebformSubmissionInterface $webform_submission, $page) {
    // Get outta here if the submission hasn't been saved yet.
    if (empty($webform_submission->id()) || empty($page)) {
      return FALSE;
    }
    return isset($this->getVisitedPages($webform_submission)[$page]);
  }

  /**
   * Gets the visited pages of a saved submission.
   *
   * All the visited pages are loaded with one query, the first time they are
   * needed in a request.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A saved webform submission entity.
   *
   * @return array
   *   The visited pages as keys.
   */
  protected function getVisitedPages(WebformSubmissionInterface $webform_submission): array {
    $sid = $webform_submission->id();
    if (!isset($this->visitedPagesMemo[$sid])) {
      $query = $this->database->select(self::TABLE, 'l');
      $query->condition('webform_id', $webform_submission->getWebform()->id());
      $query->condition('sid', $sid);
      $query->condition('operation', self::PAGE_VISITED_OPERATION);
      $query->fields('l', ['data']);
      $pages = $query->execute()->fetchCol();
      $this->visitedPagesMemo[$sid] = array_fill_keys($pages, TRUE);
    }
    return $this->visitedPagesMemo[$sid];
  }

  /**
   * Gets either all errors or errors for a specific page.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param string|null $page
   *   Set to page name if you only want the data for a particular page.
   *
   * @return array
   *   An array of errors.
   */
  public function getErrors(WebformSubmissionInterface $webform_submission, ?string $page = NULL) {
    // Get outta here if the submission hasn't been saved yet.
    if (empty($webform_submission->id())) {
      return [];
    }
    $sid = $webform_submission->id();
    // Only read the errors once per request.
    if (!isset($this->errorsMemo[$sid])) {
      $query = $this->database->select(self::TABLE, 'l');
      $query->condition('webform_id', $webform_submission->getWebform()->id());
      $query->condition('sid', $sid);
      $query->condition('operation', self::ERROR_OPERATION);
      $query->fields('l', [
        'lid',
        'sid',
        'data',
      ]);
      $query->orderBy('l.lid', 'DESC');
      $query->range(0, 1);
      $submission_log = $query->execute()->fetch();
      $this->errorsMemo[$sid] = !empty($submission_log->data) ? unserialize($submission_log->data, [
        'allowed_classes' => [
          'Drupal\Core\StringTranslation\TranslatableMarkup',
        ],
      ]) : [];
    }
    $data = $this->errorsMemo[$sid];
    // Return the data just for the page if it is requested.
    if (!empty($page)) {
      return !empty($data[$page]) ? $data[$page] : [];
    }
    // Return everything.
    return $data;
  }

  /**
   * Logs the current submission page.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param string $page
   *   The page to log.
   *
   * @throws \Exception
   */
  public function logPageVisit(WebformSubmissionInterface $webform_submission, $page) {
    // Get outta here if the submission hasn't been saved yet.
    if (empty($webform_submission->id())) {
      return;
    }
    // Set the page to the current page if it is empty.
    if (empty($page)) {
      $page = $this->getCurrentPage($webform_submission);
    }
    // Only log the page if they haven't already visited it.
    if (!$this->hasVisitedPage($webform_submission, $page)) {
      $fields = [
        'webform_id' => $webform_submission->getWebform()->id(),
        'sid' => $webform_submission->id(),
        'operation' => self::PAGE_VISITED_OPERATION,
        'handler_id' => self::HANDLER_ID,
        'uid' => $this->currentUser->id(),
        'data' => $page,
        'timestamp' => (string) $this->time->getRequestTime(),
      ];
      $query = $this->database->insert(self::TABLE, $fields);
      $query->fields($fields)->execute();
      // Mark the page as visited in the memoization array.
      $this->visitedPagesMemo[$webform_submission->id()][$page] = TRUE;
    }
  }

  /**
   * Logs the stashed submission errors.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   *
   * @throws \Exception
   */
  public function logStashedPageErrors(WebformSubmissionInterface $webform_submission) {
    $store = $this->privateTempStoreFactory->get('webformnavigation');
    $errors = $store->get(self::TEMP_STORE_KEY);
    // Get outta here if there are not any stashed errors.
    if (empty($errors)) {
      return;
    }
    $prev_errors = $this->getErrors($webform_submission);
    $new_errors = array_merge($prev_errors, $errors);
    // Log the stashed errors.
    $this->logErrors($webform_submission, $new_errors);
    // Clear the stashed errors now that they are logged.
    $store->delete(self::TEMP_STORE_KEY);
  }

  /**
   * Logs the current submission errors.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form's form_state.
   * @param string[] $pages
   *   Other validated pages whose logged errors should be replaced too.
   *
   * @throws \Exception
   */
  public function logPageErrors(WebformSubmissionInterface $webform_submission, FormStateInterface $form_state, array $pages = []) {
    $form_errors = $form_state->getErrors();
    $current_errors = $this->getErrors($webform_submission);
    $paged_errors = empty($current_errors) ? [] : $current_errors;
    $current_page = $this->getCurrentPage($webform_submission);
    // Reset the validated pages' errors with those set in the form state.
    foreach (array_merge([$current_page], $pages) as $page) {
      $paged_errors[$page] = [];
    }
    foreach ($form_errors as $element => $error) {
      $base_element = explode('][', $element)[0];
      $page = $this->getElementPage($webform_submission->getWebform(), $base_element);
      // Place error on current page if the page is empty.
      if (!empty($page) && is_string($page)) {
        $paged_errors[$page][$element] = $error;
      }
      else {
        $paged_errors[$current_page][$element] = $error;
      }
    }
    // The submitted page is the one being visited, so log it once.
    $this->logPageVisit($webform_submission, $current_page);
    // Stash the errors and return if the submission hasn't been created yet.
    if (empty($webform_submission->id())) {
      $store = $this->privateTempStoreFactory->get('webformnavigation');
      $store->set(self::TEMP_STORE_KEY, $paged_errors);
      return;
    }
    $this->logErrors($webform_submission, $paged_errors);
  }

  /**
   * Logs errors.
   *
   * The submission's errors row is updated in place, and isn't written at all
   * when the errors haven't changed.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param array $errors
   *   Array of errors to log.
   *
   * @throws \Exception
   */
  public function logErrors(WebformSubmissionInterface $webform_submission, array $errors) {
    // Get outta here if the submission hasn't been saved yet.
    if (empty($webform_submission->id())) {
      return;
    }
    if (empty($errors)) {
      return;
    }
    $webform_id = $webform_submission->getWebform()->id();
    $sid = $webform_submission->id();
    $data = serialize($errors);
    $existing = $this->database->select(self::TABLE, 'l')
      ->fields('l', ['lid', 'data'])
      ->condition('webform_id', $webform_id)
      ->condition('sid', $sid)
      ->condition('operation', self::ERROR_OPERATION)
      ->orderBy('l.lid', 'DESC')
      ->range(0, 1)
      ->execute()
      ->fetchObject();

    // Skip the write if nothing has changed.
    if ($existing && $existing->data === $data) {
      return;
    }

    $fields = [
      'handler_id' => self::HANDLER_ID,
      'uid' => $this->currentUser->id(),
      'data' => $data,
      'timestamp' => (string) $this->time->getRequestTime(),
    ];

    if ($existing) {
      $this->database->update(self::TABLE)
        ->fields($fields)
        ->condition('lid', $existing->lid)
        ->execute();
    }
    else {
      $this->database->insert(self::TABLE)
        ->fields($fields + [
          'webform_id' => $webform_id,
          'sid' => $sid,
          'operation' => self::ERROR_OPERATION,
        ])
        ->execute();
    }

    // Read the errors again when they are next needed, so that they are
    // unserialized the same way as errors logged in earlier requests.
    unset($this->errorsMemo[$webform_submission->id()]);
  }

  /**
   * Delete submission logs.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission entity.
   * @param bool $keep_visited
   *   Set to TRUE if you would like to keep the page visited logs.
   */
  public function deleteSubmissionLogs(WebformSubmissionInterface $webform_submission, bool $keep_visited = FALSE) {
    // Get outta here if the submission hasn't been saved yet.
    if (empty($webform_submission->id())) {
      return;
    }
    $query = $this->database->delete(self::TABLE);
    $query->condition('webform_id', $webform_submission->getWebform()->id());
    $query->condition('sid', $webform_submission->id());
    if ($keep_visited) {
      $query->condition('operation', self::PAGE_VISITED_OPERATION, '!=');
    }
    $query->execute();
    unset($this->errorsMemo[$webform_submission->id()]);
    if (!$keep_visited) {
      unset($this->visitedPagesMemo[$webform_submission->id()]);
    }
  }

  /**
   * Gets a page an element is located at.
   *
   * @param \Drupal\webform\WebformInterface $webform
   *   A webform entity.
   * @param string $element
   *   The element's key.
   *
   * @return mixed
   *   A page an element belongs to.
   */
  public function getElementPage(WebformInterface $webform, string $element) {
    $element = $webform->getElement($element);
    return !empty($element) && array_key_exists('#webform_parents', $element) ? $element['#webform_parents'][0] : NULL;
  }

  /**
   * Validates all pages within a submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param array $form
   *   The current form.
   *
   * @throws \Exception
   */
  public function validateAllPages(WebformSubmissionInterface $webform_submission, FormStateInterface $form_state, array $form) {
    // Get outta here if we are already validating the form.
    if ($form_state->get('validating') == TRUE) {
      return;
    }
    $form_state->set('validating', TRUE);
    $webform = $webform_submission->getWebform();
    $errors = [];
    $current_page = $this->getCurrentPage($webform_submission);
    // Get the pages the user has access to.
    $pages = array_diff(array_keys($webform->getPages('edit', $webform_submission)), ['webform_confirmation']);
    foreach ($pages as $page_name) {
      $this->logPageVisit($webform_submission, $page_name);
    }
    // Validate the submission.
    if ($webform->getThirdPartySetting('webformnavigation', 'single_pass_validation')) {
      // Validate every page in a single build of the form.
      $errors = $this->validateSubmission($webform_submission, $form, $form_state, $pages);
    }
    else {
      // Validate each page in its own build of the form.
      foreach ($pages as $page_name) {
        $form_state->set('current_page', $page_name);
        $new_errors = $this->validateSubmission($webform_submission, $form, $form_state);
        if (!empty($new_errors)) {
          $errors = array_merge($errors, $new_errors);
        }
      }
    }

    // Set the errors, and log them for every validated page so errors that
    // have been fixed are cleared.
    foreach ($errors as $name => $error) {
      $form_state->setErrorByName($name, $error);
    }
    $this->logPageErrors($webform_submission, $form_state, $pages);
    // Reset the form state to its original settings.
    $form_state->set('current_page', $current_page);
    $form_state->set('validating', FALSE);
  }

  /**
   * Validates a submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   A webform submission.
   * @param array $form
   *   The current form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string[] $pages
   *   Pages to show and validate together. When empty, only the current page
   *   is validated.
   *
   * @return array
   *   An array of errors.
   */
  private function validateSubmission(WebformSubmissionInterface $webform_submission, array $form, FormStateInterface $form_state, array $pages = []) {
    /** @var \Drupal\webform\WebformSubmissionForm $form_object */
    $form_object = $this->entityTypeManager->getFormObject('webform_submission', 'edit');
    $form_object->copyFormValuesToEntity($webform_submission, $form, $form_state);
    $form_object->setEntity($webform_submission);

    // Create an empty form state which will be populated when the submission
    // form is submitted.
    $new_form_state = new FormState();

    // Set the triggering element to an empty element to prevent
    // errors from managed files.
    // @see \Drupal\file\Element\ManagedFile::validateManagedFile
    $new_form_state->setTriggeringElement(['#parents' => []]);

    // Flag the build so it can skip display-only work, and pass on the pages
    // to show.
    // @see \Drupal\webformnavigation\Plugin\WebformHandler\WebformNavigationHandler::alterForm()
    $new_form_state->set(self::VALIDATING, TRUE);
    if ($pages) {
      $new_form_state->set(self::VALIDATE_PAGES, array_values($pages));
    }

    // Get existing error messages.
    $error_messages = $this->messenger->messagesByType(MessengerInterface::TYPE_ERROR);

    // Submit the form.
    $this->formBuilder->submitForm($form_object, $new_form_state);

    // Get the errors.
    $errors = $new_form_state->getErrors();

    // Delete all form related error messages.
    $this->messenger->deleteByType(MessengerInterface::TYPE_ERROR);

    // Restore existing error message.
    foreach ($error_messages as $error_message) {
      $this->messenger->addError($error_message);
    }

    // Return the errors.
    return $errors ?? [];
  }

  /**
   * Checks to see if the current page is available.
   *
   * @param string $page
   *   The page in question.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission in question.
   *
   * @return bool
   *   True if the page is available.
   */
  public function hasAccessToPage(string $page, WebformSubmissionInterface $webform_submission) {
    return in_array($page, $this->getAccessiblePageKeys($webform_submission), TRUE);
  }

  /**
   * Shows wizard pages that were hidden when the form was built.
   *
   * Webform hides every page except the current one by setting #access to
   * FALSE on the page and all of its elements. This restores the access each
   * element would otherwise have, so the pages can be validated together.
   *
   * @param array $form
   *   The webform submission form.
   * @param string[] $pages
   *   The pages to show.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission.
   *
   * @see \Drupal\webform\Plugin\WebformElement\WebformWizardPage::hidePage()
   * @see \Drupal\webform\Plugin\WebformElementBase::prepare()
   */
  public function showPages(array &$form, array $pages, WebformSubmissionInterface $webform_submission) {
    foreach ($pages as $page) {
      if (isset($form['elements'][$page])) {
        $this->restoreElementAccess($form['elements'][$page], $webform_submission);
      }
    }
  }

  /**
   * Restores the access of an element and its children.
   *
   * @param array $element
   *   The element.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission.
   */
  protected function restoreElementAccess(array &$element, WebformSubmissionInterface $webform_submission) {
    $key = $element['#webform_key'] ?? NULL;
    $initial_element = $key ? $webform_submission->getWebform()->getElement($key) : NULL;
    if ($initial_element) {
      // Apply the same access checks as when the element was prepared.
      $element_plugin = $this->elementManager->getElementInstance($initial_element, $webform_submission);
      $element_plugin->setEntities($webform_submission);
      $operation = $webform_submission->isCompleted() ? 'update' : 'create';
      $element['#access'] = !$element_plugin->isDisabled() && $element_plugin->checkAccessRules($operation, $initial_element);
    }
    else {
      unset($element['#access']);
    }
    foreach (Element::children($element) as $child) {
      $this->restoreElementAccess($element[$child], $webform_submission);
    }
  }

  /**
   * Gets the accessible page keys.
   *
   * The pages are computed once per submission object, and computed again
   * when the submission data changes.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission.
   *
   * @return string[]
   *   The accessible page keys.
   */
  protected function getAccessiblePageKeys(WebformSubmissionInterface $webform_submission): array {
    $this->accessiblePagesMemo ??= new \WeakMap();
    $data = $webform_submission->getData();
    $memo = $this->accessiblePagesMemo[$webform_submission] ?? NULL;
    // Conditional pages depend on the submission data, so compute the pages
    // again if the data has changed.
    if ($memo === NULL || $memo['data'] !== $data) {
      $pages = $webform_submission->getWebform()->getPages('edit', $webform_submission);
      $memo = [
        'data' => $data,
        'keys' => array_map('strval', array_keys($pages)),
      ];
      $this->accessiblePagesMemo[$webform_submission] = $memo;
    }
    return $memo['keys'];
  }

}
