<?php

declare(strict_types=1);

namespace Drupal\Tests\webformautosave\FunctionalJavascript;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Utility\Html;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformSubmissionInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that changes are saved as a draft while the user fills in the form.
 *
 * @group webformautosave
 */
#[Group('webformautosave')]
#[RunTestsInSeparateProcesses]
class AutosaveTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'dblog',
    'webform',
    'webform_submission_log',
    'webformautosave',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $webform = Webform::create([
      'id' => 'autosave_form',
      'title' => 'Autosave form',
      'elements' => <<<YAML
first_name:
  '#type': textfield
  '#title': 'First name'
favorite_color:
  '#type': select
  '#title': 'Favorite color'
  '#options':
    red: Red
    green: Green
notes:
  '#type': textarea
  '#title': 'Notes'
YAML,
    ]);
    $webform->setThirdPartySetting('webformautosave', 'auto_save', TRUE);
    $webform->setThirdPartySetting('webformautosave', 'auto_save_time', 500);
    $webform->save();

    $this->drupalLogin($this->drupalCreateUser(['access content']));
  }

  /**
   * Tests that typing in a field saves the draft.
   */
  public function testTypingSavesDraft(): void {
    $this->openAutosaveForm();
    $page = $this->getSession()->getPage();
    // The trigger used to save the draft is not shown.
    $this->assertFalse($page->find('css', '.webformautosave-trigger--wrapper')->isVisible());

    $page->findField('first_name')->focus();
    $page->fillField('first_name', 'Ada');
    $this->waitForSavedValue('first_name', 'Ada');
    $this->assertTrue($this->getSubmission()->isDraft());
    // The field keeps the focus after the draft is saved.
    $this->assertSame('first_name', $this->getSession()->evaluateScript('document.activeElement.name'));

    // Later changes are saved too.
    $page->fillField('notes', 'Likes dogs.');
    $this->waitForSavedValue('notes', 'Likes dogs.');
    $this->assertSame('Ada', $this->getSubmission()->getElementData('first_name'));
  }

  /**
   * Tests that changing a select saves the draft.
   */
  public function testSelectSavesDraft(): void {
    $this->openAutosaveForm();
    $this->getSession()->getPage()->selectFieldOption('favorite_color', 'green');
    $this->waitForSavedValue('favorite_color', 'green');
  }

  /**
   * Opens the webform and waits for the autosave behavior to be attached.
   */
  protected function openAutosaveForm(): void {
    $this->drupalGet('/webform/autosave_form');
    // The behavior hides the trigger's wrapper after binding its handlers.
    // @see Drupal.behaviors.webformautosave
    $this->assertJsCondition("document.querySelector('.webformautosave-trigger--wrapper').style.display === 'none'");
  }

  /**
   * Waits until an element's value has been saved to the draft.
   *
   * @param string $key
   *   The element key.
   * @param string $value
   *   The expected value.
   */
  protected function waitForSavedValue(string $key, string $value): void {
    $saved = $this->getSession()->getPage()->waitFor(10, function () use ($key, $value) {
      $submission = $this->getSubmission();
      return $submission && $submission->getElementData($key) === $value;
    });
    // Include the errors logged by the site, since a failed autosave request
    // is otherwise not visible to the test.
    $this->assertTrue($saved, $saved ? '' : "The $key value was saved.\nLogged errors:\n" . $this->getLoggedErrors());
  }

  /**
   * Gets the only submission of the webform.
   *
   * @return \Drupal\webform\WebformSubmissionInterface|null
   *   The submission, or NULL if there is none.
   */
  protected function getSubmission(): ?WebformSubmissionInterface {
    $ids = \Drupal::entityQuery('webform_submission')
      ->accessCheck(FALSE)
      ->condition('webform_id', 'autosave_form')
      ->execute();
    if (!$ids) {
      return NULL;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    // Only reset the cache of this submission. Resetting the whole entity
    // cache truncates the cache table while the browser may be saving it.
    $storage->resetCache($ids);
    return $storage->load(reset($ids));
  }

  /**
   * Gets the most recent errors logged by the site.
   *
   * @return string
   *   The errors, one per line, newest first.
   */
  protected function getLoggedErrors(): string {
    $rows = \Drupal::database()->select('watchdog', 'w')
      ->fields('w', ['type', 'message', 'variables'])
      ->condition('severity', RfcLogLevel::ERROR, '<=')
      ->orderBy('wid', 'DESC')
      ->range(0, 5)
      ->execute()
      ->fetchAll();
    $errors = [];
    foreach ($rows as $row) {
      $variables = unserialize($row->variables, ['allowed_classes' => FALSE]) ?: [];
      $message = new FormattableMarkup($row->message, array_filter($variables, 'is_scalar'));
      $errors[] = $row->type . ': ' . Html::decodeEntities(strip_tags((string) $message));
    }
    return $errors ? implode("\n", $errors) : 'None';
  }

}
