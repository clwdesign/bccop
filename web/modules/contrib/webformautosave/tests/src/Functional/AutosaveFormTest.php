<?php

declare(strict_types=1);

namespace Drupal\Tests\webformautosave\Functional;

use Behat\Mink\Session;
use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the autosave and optimistic locking additions to the webform.
 *
 * @group webformautosave
 */
#[Group('webformautosave')]
#[RunTestsInSeparateProcesses]
class AutosaveFormTest extends WebformBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webform_submission_log', 'webformautosave'];

  /**
   * Tests that a draft is created when the form is first opened.
   */
  public function testInitialDraft(): void {
    $this->createAutosaveWebform(['auto_save' => TRUE, 'auto_save_time' => 2000]);
    $user = $this->drupalCreateUser(['access content']);
    $this->drupalLogin($user);

    $this->drupalGet('/webform/autosave_form');
    $submissions = $this->loadSubmissions();
    $this->assertCount(1, $submissions);
    $submission = reset($submissions);
    $this->assertTrue($submission->isDraft());
    $this->assertSame($user->id(), $submission->getOwnerId());

    // The hidden autosave trigger and its settings are added.
    $this->assertSession()->elementExists('css', '.webformautosave-trigger--wrapper [data-autosave-trigger="submit"]');
    $settings = $this->getDrupalSettings();
    $this->assertSame(2000, $settings['webformautosave']['forms']['autosave_form']['autosaveTime']);

    // Reloading the form uses the same draft.
    $this->drupalGet('/webform/autosave_form');
    $this->assertCount(1, $this->loadSubmissions());
  }

  /**
   * Tests that nothing is added when autosave is disabled.
   */
  public function testAutosaveDisabled(): void {
    $this->createAutosaveWebform(['auto_save' => FALSE]);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    $this->drupalGet('/webform/autosave_form');
    $this->assertCount(0, $this->loadSubmissions());
    $this->assertSession()->elementNotExists('css', '[data-autosave-trigger="submit"]');
  }

  /**
   * Tests that a submission changed by someone else is rejected.
   */
  public function testOptimisticLocking(): void {
    $this->createAutosaveWebform(['auto_save' => TRUE, 'optimistic_locking' => TRUE]);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    // The form is only cached, with the log time it was built from, once it
    // has been saved and rebuilt, e.g. by an autosave.
    $this->drupalGet('/webform/autosave_form');
    $this->submitForm(['first_name' => 'Grace'], 'Save Draft');
    $submissions = $this->loadSubmissions();
    $submission = reset($submissions);

    // Save a change to the submission from a second browser. Log timestamps
    // have one second resolution, so wait for the change to be newer than the
    // first browser's save.
    sleep(1);
    $second = $this->openSecondSession();
    $second->visit($this->buildUrl('/webform/autosave_form'));
    $second->getPage()->fillField('first_name', 'Changed elsewhere');
    $second->getPage()->pressButton('Save Draft');
    $this->assertSame(200, $second->getStatusCode());

    $this->submitForm(['first_name' => 'Ada'], 'Submit');
    $this->assertSession()->pageTextContains('The content has been modified by another user, or you have already submitted modifications.');
    // The message links back to the submission so it can be reloaded.
    $this->assertSession()->linkByHrefExists('token=' . $submission->getToken());

    $submission = $this->loadSubmission($submission->id());
    $this->assertTrue($submission->isDraft());
    $this->assertSame('Changed elsewhere', $submission->getElementData('first_name'));
  }

  /**
   * Tests that an unchanged submission is submitted with optimistic locking.
   */
  public function testOptimisticLockingWithoutChanges(): void {
    $this->createAutosaveWebform(['auto_save' => TRUE, 'optimistic_locking' => TRUE]);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    $this->drupalGet('/webform/autosave_form');
    $this->submitForm(['first_name' => 'Ada'], 'Submit');
    $this->assertSession()->pageTextNotContains('The content has been modified by another user');

    $submissions = $this->loadSubmissions();
    $submission = reset($submissions);
    $this->assertFalse($submission->isDraft());
    $this->assertSame('Ada', $submission->getElementData('first_name'));
  }

  /**
   * Creates a webform with the given autosave settings.
   *
   * @param array $third_party_settings
   *   The webformautosave third party settings.
   *
   * @return \Drupal\webform\WebformInterface
   *   The webform.
   */
  protected function createAutosaveWebform(array $third_party_settings): WebformInterface {
    $webform = Webform::create([
      'id' => 'autosave_form',
      'title' => 'Autosave form',
      'elements' => <<<YAML
first_name:
  '#type': textfield
  '#title': 'First name'
YAML,
    ]);
    foreach ($third_party_settings as $key => $value) {
      $webform->setThirdPartySetting('webformautosave', $key, $value);
    }
    $webform->save();
    return $webform;
  }

  /**
   * Opens a second browser session logged in as the current user.
   *
   * @return \Behat\Mink\Session
   *   The session.
   */
  protected function openSecondSession(): Session {
    $driver = $this->getDefaultDriverInstance();
    // Send requests to the test site, like the default session.
    // @see \Drupal\Tests\BrowserTestBase::initMink()
    $driver->getClient()->setClient($this->container->get('http_client_factory')->fromOptions([
      'timeout' => NULL,
      'verify' => FALSE,
    ]));
    $session = new Session($driver);
    $this->mink->registerSession('second', $session);
    $session->visit($this->baseUrl);
    $session->setCookie($this->getSessionName(), $this->getSession()->getCookie($this->getSessionName()));
    return $session;
  }

  /**
   * Loads the webform's submissions.
   *
   * @return \Drupal\webform\WebformSubmissionInterface[]
   *   The submissions.
   */
  protected function loadSubmissions(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $storage->resetCache();
    return $storage->loadByProperties(['webform_id' => 'autosave_form']);
  }

}
