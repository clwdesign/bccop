<?php

declare(strict_types=1);

namespace Drupal\Tests\webformnavigation\Kernel;

use Drupal\Core\Database\Database;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionConditionsValidatorInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webformnavigation\WebformNavigationHelper;

/**
 * Tests the page visit and error logging of the navigation helper.
 *
 * @coversDefaultClass \Drupal\webformnavigation\WebformNavigationHelper
 * @group webformnavigation
 */
class WebformNavigationHelperTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webform_submission_log', 'webformnavigation'];

  /**
   * The navigation helper.
   *
   * @var \Drupal\webformnavigation\WebformNavigationHelper
   */
  protected WebformNavigationHelper $helper;

  /**
   * A webform with three pages and the navigation handler.
   *
   * @var \Drupal\webform\WebformInterface
   */
  protected WebformInterface $webform;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('webform', ['webform']);
    $this->installSchema('webform_submission_log', ['webform_submission_log']);
    $this->installSchema('webformnavigation', ['webformnavigation_log']);
    $this->installEntitySchema('webform_submission');
    $this->installConfig(['webform']);
    $this->setCurrentUser($this->createUser());

    $this->webform = Webform::create([
      'id' => 'navigation_wizard',
      'title' => 'Navigation wizard',
      'elements' => <<<YAML
page_1:
  '#type': webform_wizard_page
  '#title': 'Page one'
  first_name:
    '#type': textfield
    '#title': 'First name'
page_2:
  '#type': webform_wizard_page
  '#title': 'Page two'
  full_name:
    '#type': webform_name
    '#title': 'Full name'
page_3:
  '#type': webform_wizard_page
  '#title': 'Page three'
  comments:
    '#type': textarea
    '#title': 'Comments'
YAML,
      'handlers' => [
        'webform_navigation' => [
          'id' => 'webform_navigation',
          'handler_id' => 'webform_navigation',
          'label' => 'Webform Navigation',
          'notes' => '',
          'status' => TRUE,
          'conditions' => [],
          'weight' => 0,
          'settings' => [],
        ],
      ],
    ]);
    $this->webform->setThirdPartySetting('webformnavigation', 'forward_navigation', TRUE);
    $this->webform->save();

    $this->helper = $this->container->get('webformnavigation.helper');
  }

  /**
   * Tests that page visits are logged once per page.
   *
   * @covers ::logPageVisit
   * @covers ::hasVisitedPage
   */
  public function testPageVisits(): void {
    // A submission that has not been saved is never logged.
    $submission = $this->createSubmission(FALSE);
    $this->helper->logPageVisit($submission, 'page_2');
    $this->assertFalse($this->helper->hasVisitedPage($submission, 'page_2'));

    // Saving a new submission logs a visit to the first page.
    $submission->save();
    $this->assertTrue($this->helper->hasVisitedPage($submission, 'page_1'));
    $this->assertFalse($this->helper->hasVisitedPage($submission, 'page_2'));

    // Visiting a page again does not log it again.
    $this->helper->logPageVisit($submission, 'page_2');
    $this->helper->logPageVisit($submission, 'page_2');
    $this->assertTrue($this->helper->hasVisitedPage($submission, 'page_2'));
    $this->assertSame(['page_1', 'page_2'], $this->getLoggedVisits($submission));
  }

  /**
   * Tests getting the logged errors for all pages or one page.
   *
   * @covers ::logErrors
   * @covers ::getErrors
   */
  public function testGetErrors(): void {
    $submission = $this->createSubmission();
    $this->assertSame([], $this->helper->getErrors($submission));

    $errors = [
      'page_1' => ['first_name' => 'First name is required.'],
      'page_2' => [],
    ];
    $this->helper->logErrors($submission, $errors);
    $this->assertSame($errors, $this->helper->getErrors($submission));
    $this->assertSame($errors['page_1'], $this->helper->getErrors($submission, 'page_1'));
    $this->assertSame([], $this->helper->getErrors($submission, 'page_2'));
    $this->assertSame([], $this->helper->getErrors($submission, 'page_3'));
  }

  /**
   * Tests that form errors are logged under the page of their element.
   *
   * @covers ::logPageErrors
   * @covers ::getElementPage
   */
  public function testLogPageErrors(): void {
    $submission = $this->createSubmission();
    $submission->setCurrentPage('page_1');
    $this->helper->logErrors($submission, [
      'page_1' => ['first_name' => 'An old error that has been fixed.'],
      'page_3' => ['comments' => 'An error on a page that was not validated.'],
    ]);

    $form_state = new FormState();
    // An error on a composite's sub-element belongs to the composite's page.
    $form_state->setErrorByName('full_name][first', 'First is required.');
    // An error that does not belong to an element goes on the current page.
    $form_state->setErrorByName('not_an_element', 'Something went wrong.');
    $this->helper->logPageErrors($submission, $form_state);

    $this->assertEquals([
      'page_1' => ['not_an_element' => 'Something went wrong.'],
      'page_2' => ['full_name][first' => 'First is required.'],
      'page_3' => ['comments' => 'An error on a page that was not validated.'],
    ], $this->helper->getErrors($submission));
    // Only one error log is kept per submission.
    $this->assertSame(1, $this->countLogs($submission, WebformNavigationHelper::ERROR_OPERATION));
  }

  /**
   * Tests that errors for a new submission are logged once it is saved.
   *
   * @covers ::logPageErrors
   * @covers ::logStashedPageErrors
   */
  public function testStashedErrors(): void {
    $submission = $this->createSubmission(FALSE);
    $form_state = new FormState();
    $form_state->setErrorByName('first_name', 'First name is required.');
    $this->helper->logPageErrors($submission, $form_state);

    // Saving the submission logs the stashed errors.
    $submission->save();
    $this->assertEquals([
      'page_1' => ['first_name' => 'First name is required.'],
    ], $this->helper->getErrors($submission));
    // The stash is cleared once it is logged.
    $store = $this->container->get('tempstore.private')->get('webformnavigation');
    $this->assertNull($store->get(WebformNavigationHelper::TEMP_STORE_KEY));
  }

  /**
   * Tests that a submission's logs are deleted with the submission.
   *
   * @covers ::deleteSubmissionLogs
   */
  public function testLogsDeletedWithSubmission(): void {
    $submission = $this->createSubmission();
    $other_submission = $this->createSubmission();
    $this->helper->logPageVisit($submission, 'page_2');
    $this->helper->logErrors($submission, ['page_2' => ['full_name' => 'Error']]);

    $submission->delete();
    $this->assertSame(0, $this->countLogs($submission));
    $this->assertSame(1, $this->countLogs($other_submission));
  }

  /**
   * Tests that the logs are only read once per request.
   *
   * @covers ::getErrors
   * @covers ::hasVisitedPage
   */
  public function testLogsReadOnce(): void {
    $submission = $this->createSubmission();
    $this->helper->logPageVisit($submission, 'page_2');
    $errors = ['page_2' => ['full_name' => 'Full name is required.']];
    $this->helper->logErrors($submission, $errors);

    // Start again with nothing read, as in a new request.
    $this->container->set('webformnavigation.helper', NULL);
    $helper = $this->container->get('webformnavigation.helper');

    $queries = $this->countLogQueries(function () use ($helper, $submission, $errors): void {
      $this->assertTrue($helper->hasVisitedPage($submission, 'page_1'));
      $this->assertTrue($helper->hasVisitedPage($submission, 'page_2'));
      $this->assertFalse($helper->hasVisitedPage($submission, 'page_3'));
      $this->assertSame($errors['page_2'], $helper->getErrors($submission, 'page_2'));
      $this->assertSame([], $helper->getErrors($submission, 'page_3'));
      $this->assertSame($errors, $helper->getErrors($submission));
    });
    // One query for the visited pages and one for the errors.
    $this->assertSame(2, $queries);
  }

  /**
   * Tests the number of queries does not grow with the number of errors.
   *
   * @covers ::logPageErrors
   */
  public function testQueryCountDoesNotGrowWithErrors(): void {
    $submission = $this->createSubmission();
    $count_queries = function (array $errors) use ($submission): int {
      Database::startLog('webformnavigation_test');
      $form_state = new FormState();
      foreach ($errors as $name => $message) {
        $form_state->setErrorByName($name, $message);
      }
      $this->helper->logPageErrors($submission, $form_state);
      return count(Database::getLog('webformnavigation_test'));
    };
    // Log the page visit and the first errors row.
    $count_queries(['first_name' => 'First name is required.']);
    $one = $count_queries(['full_name' => 'Full name is required.']);
    $two = $count_queries([
      'first_name' => 'First name is required.',
      'full_name' => 'Full name is required.',
    ]);
    $this->assertSame($one, $two);
  }

  /**
   * Tests that the errors row is updated in place, and only when it changes.
   *
   * @covers ::logPageErrors
   * @covers ::logErrors
   */
  public function testErrorsRowUpdatedInPlace(): void {
    $submission = $this->createSubmission();
    $submission->setCurrentPage('page_1');
    $log_page_errors = function (array $errors) use ($submission): void {
      $form_state = new FormState();
      foreach ($errors as $name => $message) {
        $form_state->setErrorByName($name, $message);
      }
      $this->helper->logPageErrors($submission, $form_state);
    };
    $database = $this->container->get('database');
    $get_errors_rows = fn (): array => $database->select(WebformNavigationHelper::TABLE, 'l')
      ->fields('l', ['lid', 'timestamp'])
      ->condition('sid', $submission->id())
      ->condition('operation', WebformNavigationHelper::ERROR_OPERATION)
      ->execute()
      ->fetchAllKeyed();

    $log_page_errors(['first_name' => 'First name is required.']);
    $rows = $get_errors_rows();
    $this->assertCount(1, $rows);
    $lid = array_key_first($rows);

    // Changed errors update the existing row instead of replacing it.
    $log_page_errors(['full_name' => 'Full name is required.']);
    $this->assertSame([$lid], array_keys($get_errors_rows()));
    $this->assertSame(['full_name' => 'Full name is required.'], $this->helper->getErrors($submission, 'page_2'));

    // Unchanged errors are not written again.
    $database->update(WebformNavigationHelper::TABLE)
      ->fields(['timestamp' => 1])
      ->condition('lid', $lid)
      ->execute();
    $log_page_errors(['full_name' => 'Full name is required.']);
    $rows = $get_errors_rows();
    $this->assertSame([$lid], array_keys($rows));
    $this->assertSame('1', (string) $rows[$lid]);
  }

  /**
   * Tests that reads reflect writes made in the same request.
   *
   * @covers ::getErrors
   * @covers ::hasVisitedPage
   * @covers ::logPageVisit
   * @covers ::logErrors
   * @covers ::deleteSubmissionLogs
   */
  public function testLogsUpdatedAfterWrites(): void {
    $submission = $this->createSubmission();
    $this->assertFalse($this->helper->hasVisitedPage($submission, 'page_2'));
    $this->assertSame([], $this->helper->getErrors($submission));

    $this->helper->logPageVisit($submission, 'page_2');
    $this->assertTrue($this->helper->hasVisitedPage($submission, 'page_2'));

    $errors = ['page_2' => ['full_name' => 'Full name is required.']];
    $this->helper->logErrors($submission, $errors);
    $this->assertSame($errors, $this->helper->getErrors($submission));
    $this->assertSame($errors['page_2'], $this->helper->getErrors($submission, 'page_2'));

    $errors = ['page_2' => [], 'page_3' => ['comments' => 'Comments are required.']];
    $this->helper->logErrors($submission, $errors);
    $this->assertSame($errors, $this->helper->getErrors($submission));

    // Another submission has its own logs.
    $other_submission = $this->createSubmission();
    $this->assertFalse($this->helper->hasVisitedPage($other_submission, 'page_2'));
    $this->assertSame([], $this->helper->getErrors($other_submission));

    // Deleting the errors can keep the visited pages.
    $this->helper->deleteSubmissionLogs($submission, TRUE);
    $this->assertSame([], $this->helper->getErrors($submission));
    $this->assertTrue($this->helper->hasVisitedPage($submission, 'page_2'));

    $this->helper->deleteSubmissionLogs($submission);
    $this->assertFalse($this->helper->hasVisitedPage($submission, 'page_1'));
    $this->assertFalse($this->helper->hasVisitedPage($submission, 'page_2'));
  }

  /**
   * Tests that progress bar and tracker get has-errors/complete classes.
   *
   * @covers ::getErrors
   * @covers ::hasVisitedPage
   */
  public function testProgressClasses(): void {
    $submission = $this->createSubmission();
    $this->helper->logErrors($submission, [
      'page_1' => ['first_name' => 'First name is required.'],
      'page_2' => [],
    ]);

    $variables = [
      'webform' => $this->webform,
      'webform_submission' => $submission,
      'operation' => 'edit',
      'current_page' => 'page_1',
    ];
    $this->container->get('module_handler')->loadInclude('webformnavigation', 'module');

    $tracker = $variables;
    webformnavigation_preprocess_webform_progress_tracker($tracker);
    $this->assertContains('has-errors', $tracker['page_classes']['page_1']);
    $this->assertContains('is-active', $tracker['page_classes']['page_1']);
    $this->assertContains('is-complete', $tracker['page_classes']['page_2']);
    $this->assertNotContains('has-errors', $tracker['page_classes']['page_2']);

    $bar = $variables;
    webformnavigation_preprocess_webform_progress_bar($bar);
    $this->assertContains('webform-progress-bar__page--errors', $bar['page_classes']['page_1']);
    $this->assertContains('webform-progress-bar__page--current', $bar['page_classes']['page_1']);
    $this->assertContains('webform-progress-bar__page--done', $bar['page_classes']['page_2']);
  }

  /**
   * Counts the queries on the log table made by a callback.
   *
   * @param callable $callback
   *   The callback.
   *
   * @return int
   *   The number of queries on the log table.
   */
  protected function countLogQueries(callable $callback): int {
    Database::startLog('webformnavigation_test');
    $callback();
    $queries = Database::getLog('webformnavigation_test');
    return count(array_filter($queries, fn (array $query): bool => str_contains($query['query'], WebformNavigationHelper::TABLE)));
  }

  /**
   * Creates a submission for the test webform.
   *
   * @param bool $save
   *   Whether to save the submission.
   *
   * @return \Drupal\webform\WebformSubmissionInterface
   *   The submission.
   */
  protected function createSubmission(bool $save = TRUE): WebformSubmissionInterface {
    $submission = WebformSubmission::create(['webform_id' => $this->webform->id()]);
    if ($save) {
      $submission->save();
    }
    return $submission;
  }

  /**
   * Gets the pages logged as visited for a submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   *
   * @return string[]
   *   The visited pages, in the order they were logged.
   */
  protected function getLoggedVisits(WebformSubmissionInterface $submission): array {
    return $this->container->get('database')
      ->select(WebformNavigationHelper::TABLE, 'l')
      ->fields('l', ['data'])
      ->condition('sid', $submission->id())
      ->condition('operation', WebformNavigationHelper::PAGE_VISITED_OPERATION)
      ->orderBy('lid')
      ->execute()
      ->fetchCol();
  }

  /**
   * Counts the log rows of a submission.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $submission
   *   The submission.
   * @param string|null $operation
   *   Only count rows for this operation.
   *
   * @return int
   *   The number of rows.
   */
  protected function countLogs(WebformSubmissionInterface $submission, ?string $operation = NULL): int {
    $query = $this->container->get('database')
      ->select(WebformNavigationHelper::TABLE, 'l')
      ->condition('sid', $submission->id());
    if ($operation) {
      $query->condition('operation', $operation);
    }
    return (int) $query->countQuery()->execute()->fetchField();
  }

  /**
   * Tests the current page of a submission.
   *
   * @covers ::getCurrentPage
   */
  public function testGetCurrentPage(): void {
    // A submission without a current page starts on the first page.
    $submission = $this->createSubmission(FALSE);
    $this->assertSame('page_1', $this->helper->getCurrentPage($submission));

    // Otherwise the submission's current page is used.
    $submission->setCurrentPage('page_2');
    $this->assertSame('page_2', $this->helper->getCurrentPage($submission));

    // The first page is the first one the submission has access to.
    $submission = $this->createConditionalSubmission();
    $this->assertSame('page_main', $this->helper->getCurrentPage($submission));
    $submission->setElementData('show_intro', 1);
    $this->assertSame('page_intro', $this->helper->getCurrentPage($submission));
  }

  /**
   * Tests access to conditional pages.
   *
   * @covers ::hasAccessToPage
   */
  public function testHasAccessToPage(): void {
    $submission = $this->createConditionalSubmission();
    $this->assertTrue($this->helper->hasAccessToPage('page_main', $submission));
    $this->assertFalse($this->helper->hasAccessToPage('page_intro', $submission));
    $this->assertFalse($this->helper->hasAccessToPage('missing_page', $submission));

    // Access follows changes to the submission data.
    $submission->setElementData('show_intro', 1);
    $this->assertTrue($this->helper->hasAccessToPage('page_intro', $submission));

    // Each submission gets its own pages.
    $other_submission = $this->createConditionalSubmission();
    $this->assertFalse($this->helper->hasAccessToPage('page_intro', $other_submission));
  }

  /**
   * Tests that the pages are only evaluated again when the data changes.
   *
   * @covers ::hasAccessToPage
   */
  public function testPagesEvaluatedOnce(): void {
    $submission = $this->createConditionalSubmission();
    $validator = $this->container->get('webform_submission.conditions_validator');
    $spy = $this->createMock(WebformSubmissionConditionsValidatorInterface::class);
    $spy->expects($this->exactly(2))
      ->method('buildPages')
      ->willReturnCallback(fn (array $pages, WebformSubmissionInterface $webform_submission) => $validator->buildPages($pages, $webform_submission));
    $this->container->set('webform_submission.conditions_validator', $spy);

    foreach (['page_intro', 'page_main', 'page_end'] as $page) {
      $this->helper->hasAccessToPage($page, $submission);
    }
    $submission->setElementData('show_intro', 1);
    foreach (['page_intro', 'page_main', 'page_end'] as $page) {
      $this->helper->hasAccessToPage($page, $submission);
    }
  }

  /**
   * Tests that a set current page is returned without evaluating the pages.
   *
   * @covers ::getCurrentPage
   */
  public function testCurrentPageSkipsPages(): void {
    $submission = $this->createConditionalSubmission();
    $submission->setCurrentPage('page_end');
    $spy = $this->createMock(WebformSubmissionConditionsValidatorInterface::class);
    $spy->expects($this->never())->method('buildPages');
    $this->container->set('webform_submission.conditions_validator', $spy);
    $this->assertSame('page_end', $this->helper->getCurrentPage($submission));
  }

  /**
   * Creates a submission for a webform with a conditional first page.
   *
   * The first page is only shown when "show_intro" is checked, and the page
   * states are evaluated for the progress bar.
   *
   * @return \Drupal\webform\WebformSubmissionInterface
   *   The submission, with "show_intro" not checked.
   */
  protected function createConditionalSubmission(): WebformSubmissionInterface {
    if (!Webform::load('conditional_wizard')) {
      $webform = Webform::create([
        'id' => 'conditional_wizard',
        'title' => 'Conditional wizard',
        'elements' => <<<YAML
page_intro:
  '#type': webform_wizard_page
  '#title': 'Introduction'
  '#states':
    visible:
      ':input[name="show_intro"]':
        checked: true
  intro:
    '#type': textfield
    '#title': 'Introduction'
page_main:
  '#type': webform_wizard_page
  '#title': 'Main'
  show_intro:
    '#type': checkbox
    '#title': 'Show the introduction'
page_end:
  '#type': webform_wizard_page
  '#title': 'End'
YAML,
      ]);
      $webform->setSetting('wizard_progress_states', TRUE);
      $webform->save();
    }
    return WebformSubmission::create([
      'webform_id' => 'conditional_wizard',
      'data' => ['show_intro' => 0],
    ]);
  }

}
