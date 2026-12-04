<?php

declare(strict_types=1);

namespace Drupal\Tests\webformautosave\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that autosave does not run alongside a normal submit.
 *
 * @group webformautosave
 */
#[Group('webformautosave')]
#[RunTestsInSeparateProcesses]
class AutosaveConcurrencyTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'webform',
    'webform_submission_log',
    'webformautosave',
    'webformautosave_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $webform = Webform::create([
      'id' => 'autosave_wizard',
      'title' => 'Autosave wizard',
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
  last_name:
    '#type': textfield
    '#title': 'Last name'
YAML,
    ]);
    $webform->setSetting('draft', 'all');
    $webform->setSetting('draft_auto_save', TRUE);
    $webform->setSetting('purge', 'draft');
    $webform->setThirdPartySetting('webformautosave', 'auto_save', TRUE);
    $webform->setThirdPartySetting('webformautosave', 'auto_save_time', 1000);
    $webform->save();

    $this->drupalLogin($this->drupalCreateUser(['access content']));
  }

  /**
   * Tests that a scheduled autosave is cancelled by a normal submit.
   */
  public function testScheduledAutosaveCancelledBySubmit(): void {
    // Keep the submit in flight past the autosave delay.
    $this->setDelays(['submit' => 3000]);

    $this->drupalGet('/webform/autosave_wizard');
    $this->getSession()->getPage()->fillField('First name', 'Ada');
    $this->getSession()->getPage()->pressButton('edit-wizard-next');
    $this->assertNotNull($this->assertSession()->waitForField('Last name', 10000));
    // Give a stray autosave time to arrive.
    sleep(2);

    $this->assertSame(['submit'], array_column($this->getSaves(), 'type'));
    $this->assertSubmittedValue('first_name', 'Ada');
  }

  /**
   * Tests that a submit waits for an autosave that is in flight.
   */
  public function testSubmitWaitsForAutosaveInFlight(): void {
    // Keep the autosave in flight long enough to click Next during it.
    $this->setDelays(['autosave' => 3000]);

    $this->drupalGet('/webform/autosave_wizard');
    $this->getSession()->getPage()->fillField('First name', 'Ada');
    // Wait for the autosave to start.
    $this->waitForSaves(1);
    $this->getSession()->getPage()->fillField('First name', 'Grace');
    $this->getSession()->getPage()->pressButton('edit-wizard-next');
    $this->assertNotNull($this->assertSession()->waitForField('Last name', 15000));

    $saves = $this->getSaves();
    $this->assertSame(['autosave', 'submit'], array_column($saves, 'type'));
    // The submit must not be sent until the autosave has finished.
    $this->assertArrayHasKey('end', $saves[0]);
    $this->assertGreaterThanOrEqual($saves[0]['end'], $saves[1]['start']);
    $this->assertSubmittedValue('first_name', 'Grace');
  }

  /**
   * Tests that a submit held back by a failed autosave still goes through.
   */
  public function testSubmitAfterFailedAutosave(): void {
    // The failed Ajax request is reported as a JavaScript error.
    $this->failOnJavascriptConsoleErrors = FALSE;
    $this->setDelays(['autosave' => 3000]);
    \Drupal::state()->set('webformautosave_test.fail_autosave', TRUE);

    $this->drupalGet('/webform/autosave_wizard');
    $this->getSession()->getPage()->fillField('First name', 'Ada');
    // Wait for the autosave to start, then submit while it is in flight.
    $this->waitForSaves(1);
    $this->getSession()->getPage()->pressButton('edit-wizard-next');
    $this->assertNotNull($this->assertSession()->waitForField('Last name', 15000));

    $this->assertSame(['autosave', 'submit'], array_column($this->getSaves(), 'type'));
    $this->assertSubmittedValue('first_name', 'Ada');
  }

  /**
   * Tests that a click which does not submit the form keeps the autosave.
   */
  public function testAutosaveKeptWhenSubmitIsBlocked(): void {
    // A required field makes the browser block the Next submit.
    $webform = Webform::load('autosave_wizard');
    $elements = $webform->getElementsDecoded();
    $elements['page_1']['nickname'] = [
      '#type' => 'textfield',
      '#title' => 'Nickname',
      '#required' => TRUE,
    ];
    $webform->setElements($elements)->save();

    $this->drupalGet('/webform/autosave_wizard');
    $this->getSession()->getPage()->fillField('First name', 'Ada');
    $this->getSession()->getPage()->pressButton('edit-wizard-next');
    $this->waitForFinishedSaves(1);

    $this->assertSession()->fieldNotExists('Last name');
    $this->assertSame(['autosave'], array_column($this->getSaves(), 'type'));
    $this->assertSubmittedValue('first_name', 'Ada');
  }

  /**
   * Tests that changes made while an autosave is in flight are saved.
   */
  public function testChangesDuringAutosaveAreSaved(): void {
    $this->setDelays(['autosave' => 3000]);

    $this->drupalGet('/webform/autosave_wizard');
    $this->getSession()->getPage()->fillField('First name', 'Ada');
    // Wait for the autosave to start, then change the field during it.
    $this->waitForSaves(1);
    $this->getSession()->getPage()->fillField('First name', 'Grace');
    $this->waitForFinishedSaves(2);

    $this->assertSame(['autosave', 'autosave'], array_column($this->getSaves(), 'type'));
    $this->assertSubmittedValue('first_name', 'Grace');
  }

  /**
   * Tests that Ajax page changes do not add more document submit listeners.
   */
  public function testAjaxRebuildsDoNotAddListeners(): void {
    $webform = Webform::load('autosave_wizard');
    $webform->setSetting('ajax', TRUE);
    $webform->save();

    $this->drupalGet('/webform/autosave_wizard');
    $count = $this->getSession()->evaluateScript('window.webformautosaveTestSubmitListeners');
    // Element IDs change on Ajax rebuilds, so find the buttons by class.
    $page = $this->getSession()->getPage();
    $page->find('css', '.webform-button--next')->press();
    $this->assertNotNull($this->assertSession()->waitForField('Last name'));
    $page->find('css', '.webform-button--previous')->press();
    $this->assertNotNull($this->assertSession()->waitForField('First name'));
    $page->find('css', '.webform-button--next')->press();
    $this->assertNotNull($this->assertSession()->waitForField('Last name'));

    $this->assertGreaterThan(0, $count);
    $this->assertSame($count, $this->getSession()->evaluateScript('window.webformautosaveTestSubmitListeners'));
  }

  /**
   * Sets how long the test module delays each kind of save.
   *
   * @param array $delays
   *   Delays in milliseconds, keyed by 'autosave' or 'submit'.
   */
  protected function setDelays(array $delays): void {
    \Drupal::state()->set('webformautosave_test.delays', $delays);
  }

  /**
   * Gets the saves recorded by the test module.
   *
   * @return array
   *   The recorded saves, in the order they started, each with a 'type',
   *   'start' time and, once finished, an 'end' time.
   */
  protected function getSaves(): array {
    $saves = [];
    $log = @file('public://webformautosave_test.log') ?: [];
    foreach ($log as $line) {
      $record = json_decode($line, TRUE);
      if ($record['event'] === 'start') {
        $saves[] = ['type' => $record['type'], 'start' => $record['time']];
        continue;
      }
      // Match the end to the earliest unfinished save of the same type.
      foreach ($saves as &$save) {
        if ($save['type'] === $record['type'] && !isset($save['end'])) {
          $save['end'] = $record['time'];
          break;
        }
      }
      unset($save);
    }
    usort($saves, fn ($a, $b) => $a['start'] <=> $b['start']);
    return $saves;
  }

  /**
   * Waits until a number of saves have started.
   *
   * @param int $count
   *   The number of saves to wait for.
   */
  protected function waitForSaves(int $count): void {
    $this->assertTrue($this->getSession()->getPage()->waitFor(10, fn () => count($this->getSaves()) >= $count));
  }

  /**
   * Waits until a number of saves have finished.
   *
   * @param int $count
   *   The number of saves to wait for.
   */
  protected function waitForFinishedSaves(int $count): void {
    $finished = fn () => count(array_filter($this->getSaves(), fn ($save) => isset($save['end'])));
    $this->assertTrue($this->getSession()->getPage()->waitFor(15, fn () => $finished() >= $count));
  }

  /**
   * Asserts the stored value of an element in the only submission.
   *
   * @param string $key
   *   The element key.
   * @param string $value
   *   The expected value.
   */
  protected function assertSubmittedValue(string $key, string $value): void {
    $storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $ids = \Drupal::entityQuery('webform_submission')
      ->accessCheck(FALSE)
      ->condition('webform_id', 'autosave_wizard')
      ->execute();
    $this->assertCount(1, $ids);
    // The test module records the end of a save before its transaction is
    // committed, so wait for the value to be stored. Only reset the cache of
    // this submission, since resetting the whole entity cache truncates the
    // cache table while a save may still be running.
    $stored = $this->getSession()->getPage()->waitFor(10, function () use ($storage, $ids, $key, $value) {
      $storage->resetCache($ids);
      return $storage->load(reset($ids))->getElementData($key) === $value;
    });
    $this->assertTrue($stored, "The $key value $value was stored.");
  }

}
