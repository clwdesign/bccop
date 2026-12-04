<?php

declare(strict_types=1);

namespace Drupal\Tests\webformnavigation\Functional;

use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;

/**
 * Tests validating every page on the final submit.
 *
 * @group webformnavigation
 */
class ValidateAllPagesTest extends WebformBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'webform',
    'webformnavigation',
    'webformnavigation_test',
  ];

  /**
   * Tests that skipped pages are validated on the final submit.
   *
   * @param bool $single_pass
   *   Whether to validate all pages in a single pass.
   * @param array $expected_builds
   *   The pages listed for each form built to validate the submission.
   *
   * @dataProvider providerValidateAllPages
   */
  public function testValidateAllPages(bool $single_pass, array $expected_builds): void {
    $this->createNavigationWebform($single_pass);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    // Skip to the last page without filling in the required fields, and
    // submit.
    $this->drupalGet('/webform/navigation_wizard');
    $this->submitForm([], 'Next >');
    $this->submitForm([], 'Next >');
    $this->submitForm(['comments' => 'Hello'], 'Submit');

    // Each skipped page's errors are reported.
    $this->assertSession()->pageTextContains('Page one Page');
    $this->assertSession()->pageTextContains('First name field is required.');
    $this->assertSession()->pageTextContains('Page two Page');
    $this->assertSession()->pageTextContains('Favorite color field is required.');
    $this->assertSession()->pageTextNotContains('Page three Page');
    // Elements the user has no access to are not validated.
    $this->assertSession()->pageTextNotContains('Staff notes');
    $this->assertFalse($this->loadOnlySubmission()->isCompleted());
    $this->assertSame($expected_builds, $this->getValidationBuilds());

    // Fix the errors and submit again.
    $this->submitForm([], '< Previous');
    $this->submitForm([], '< Previous');
    $this->submitForm(['first_name' => 'Ada'], 'Next >');
    $this->submitForm(['favorite_color' => 'Green'], 'Next >');
    $this->submitForm([], 'Submit');

    // The errors logged by the first submit are cleared.
    $this->assertSession()->pageTextNotContains('Page one Page');
    $this->assertSession()->pageTextNotContains('Page two Page');
    $submission = $this->loadOnlySubmission();
    $this->assertTrue($submission->isCompleted());
    $this->assertSame('Ada', $submission->getElementData('first_name'));
    $this->assertSame('Green', $submission->getElementData('favorite_color'));
    $this->assertSame('Hello', $submission->getElementData('comments'));
  }

  /**
   * Tests that an error fixed from another page is cleared.
   *
   * @param bool $single_pass
   *   Whether to validate all pages in a single pass.
   *
   * @dataProvider providerSinglePass
   */
  public function testErrorFixedFromAnotherPageIsCleared(bool $single_pass): void {
    $this->createNavigationWebform($single_pass);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    // Checking the box on the last page makes a field on page two required.
    $this->drupalGet('/webform/navigation_wizard');
    $this->submitForm(['first_name' => 'Ada'], 'Next >');
    $this->submitForm(['favorite_color' => 'Green'], 'Next >');
    $this->submitForm(['has_pet' => TRUE], 'Submit');
    $this->assertSession()->pageTextContains('Page two Page');
    $this->assertSession()->pageTextContains('Pet name field is required.');

    // Unchecking it on the last page fixes the error without visiting page
    // two again.
    $this->submitForm(['has_pet' => FALSE], 'Submit');
    $this->assertSession()->pageTextNotContains('Page two Page');
    $this->assertTrue($this->loadOnlySubmission()->isCompleted());
  }

  /**
   * Data provider for tests run with and without single pass validation.
   *
   * @return array
   *   Test cases.
   */
  public static function providerSinglePass(): array {
    return [
      'one build per page' => [FALSE],
      'single pass' => [TRUE],
    ];
  }

  /**
   * Data provider for testValidateAllPages().
   *
   * @return array
   *   Test cases.
   */
  public static function providerValidateAllPages(): array {
    $pages = ['page_1', 'page_2', 'page_3'];
    return [
      'one build per page' => [FALSE, [[], [], []]],
      'single pass' => [TRUE, [$pages]],
    ];
  }

  /**
   * Creates a three page webform with the navigation handler.
   *
   * @param bool $single_pass
   *   Whether to validate all pages in a single pass.
   */
  protected function createNavigationWebform(bool $single_pass): void {
    $webform = Webform::create([
      'id' => 'navigation_wizard',
      'title' => 'Navigation wizard',
      'elements' => <<<YAML
page_1:
  '#type': webform_wizard_page
  '#title': 'Page one'
  first_name:
    '#type': textfield
    '#title': 'First name'
    '#required': true
page_2:
  '#type': webform_wizard_page
  '#title': 'Page two'
  favorite_color:
    '#type': textfield
    '#title': 'Favorite color'
    '#required': true
  staff_notes:
    '#type': textfield
    '#title': 'Staff notes'
    '#required': true
    '#private': true
  pet_name:
    '#type': textfield
    '#title': 'Pet name'
    '#states':
      required:
        ':input[name="has_pet"]':
          checked: true
page_3:
  '#type': webform_wizard_page
  '#title': 'Page three'
  comments:
    '#type': textarea
    '#title': 'Comments'
  has_pet:
    '#type': checkbox
    '#title': 'I have a pet'
YAML,
    ]);
    $webform->setSetting('draft_auto_save', TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'forward_navigation', TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'prevent_next_validation', TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'single_pass_validation', $single_pass);
    $webform->save();
    $handler = \Drupal::service('plugin.manager.webform.handler')->createInstance('webform_navigation');
    $handler->setHandlerId('webform_navigation');
    $webform->addWebformHandler($handler);
  }

  /**
   * Loads the only submission.
   *
   * @return \Drupal\webform\Entity\WebformSubmission
   *   The submission.
   */
  protected function loadOnlySubmission(): WebformSubmission {
    $storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $storage->resetCache();
    $submissions = $storage->loadByProperties(['webform_id' => 'navigation_wizard']);
    $this->assertCount(1, $submissions);
    return reset($submissions);
  }

  /**
   * Gets the forms built to validate the submission.
   *
   * @return array
   *   The pages listed for each build.
   */
  protected function getValidationBuilds(): array {
    \Drupal::state()->resetCache();
    return \Drupal::state()->get('webformnavigation_test.validation_builds', []);
  }

}
