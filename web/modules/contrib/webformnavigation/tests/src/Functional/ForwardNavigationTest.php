<?php

declare(strict_types=1);

namespace Drupal\Tests\webformnavigation\Functional;

use Drupal\Tests\webform\Functional\WebformBrowserTestBase;
use Drupal\webform\Entity\Webform;

/**
 * Tests navigating between wizard pages.
 *
 * @group webformnavigation
 */
class ForwardNavigationTest extends WebformBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webformnavigation'];

  /**
   * Classes added to the progress tracker pages.
   */
  const TRACKER_CLASSES = [
    'page' => 'progress-step',
    'errors' => 'has-errors',
    'complete' => 'is-complete',
    'current' => 'is-active',
  ];

  /**
   * Classes added to the progress bar pages.
   */
  const BAR_CLASSES = [
    'page' => 'webform-progress-bar__page',
    'errors' => 'webform-progress-bar__page--errors',
    'complete' => 'webform-progress-bar__page--done',
    'current' => 'webform-progress-bar__page--current',
  ];

  /**
   * Tests skipping ahead and the errors shown for skipped pages.
   *
   * @param bool $tracker
   *   Whether the progress tracker or the progress bar is displayed.
   * @param string[] $classes
   *   The classes added to the progress pages.
   *
   * @dataProvider providerProgress
   */
  public function testForwardNavigation(bool $tracker, array $classes): void {
    if (!$tracker) {
      $this->config('webform.settings')
        ->set('libraries.excluded_libraries', ['progress-tracker'])
        ->save();
    }
    $this->createNavigationWebform(TRUE);
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    // Every page can be reached from the first page.
    $this->drupalGet('/webform/navigation_wizard');
    $this->assertSession()->buttonExists('webform_wizard_page-page_2');
    $this->assertSession()->buttonExists('webform_wizard_page-page_3');
    $this->assertPageClasses('page_1', [$classes['page'], $classes['current']], $classes);

    // Skipping ahead leaves the required field on page one empty.
    $this->submitForm([], 'webform_wizard_page-page_3');
    $this->assertSession()->fieldExists('comments');
    $this->assertSession()->pageTextNotContains('First name field is required.');
    $this->assertPageClasses('page_1', [$classes['page'], $classes['errors']], $classes);
    $this->assertPageClasses('page_2', [$classes['page']], $classes);
    $this->assertPageClasses('page_3', [$classes['page'], $classes['current']], $classes);

    // Going back shows the page's errors.
    $this->submitForm([], 'webform_wizard_page-page_1');
    $this->assertSession()->fieldExists('first_name');
    $this->assertSession()->pageTextContains('First name field is required.');

    // Fixing them marks the page complete.
    $this->submitForm(['first_name' => 'Ada'], 'webform_wizard_page-page_2');
    $this->assertSession()->fieldExists('favorite_color');
    $this->assertSession()->pageTextNotContains('First name field is required.');
    $this->assertPageClasses('page_1', [$classes['page'], $classes['complete']], $classes);
    $this->assertPageClasses('page_2', [$classes['page'], $classes['current']], $classes);
  }

  /**
   * Data provider for testForwardNavigation().
   *
   * @return array
   *   Test cases.
   */
  public static function providerProgress(): array {
    return [
      'progress tracker' => [TRUE, self::TRACKER_CLASSES],
      'progress bar' => [FALSE, self::BAR_CLASSES],
    ];
  }

  /**
   * Tests that later pages can only be reached with forward navigation.
   */
  public function testWithoutForwardNavigation(): void {
    $webform = $this->createNavigationWebform(FALSE);
    $webform->setSetting('wizard_progress_link', TRUE)->save();
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    $this->drupalGet('/webform/navigation_wizard');
    $this->assertSession()->buttonNotExists('webform_wizard_page-page_2');
    $this->assertSession()->buttonNotExists('webform_wizard_page-page_3');
  }

  /**
   * Tests the next button with and without validation.
   *
   * @param bool $prevent_next_validation
   *   Whether to prevent validation when pressing next.
   *
   * @dataProvider providerPreventNextValidation
   */
  public function testPreventNextValidation(bool $prevent_next_validation): void {
    $webform = $this->createNavigationWebform(TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'prevent_next_validation', $prevent_next_validation)->save();
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    $this->drupalGet('/webform/navigation_wizard');
    $this->submitForm([], 'Next >');
    if ($prevent_next_validation) {
      $this->assertSession()->fieldExists('favorite_color');
      $this->assertSession()->pageTextNotContains('First name field is required.');
    }
    else {
      $this->assertSession()->fieldExists('first_name');
      $this->assertSession()->pageTextContains('First name field is required.');
    }
  }

  /**
   * Data provider for testPreventNextValidation().
   *
   * @return array
   *   Test cases.
   */
  public static function providerPreventNextValidation(): array {
    return [
      'validation prevented' => [TRUE],
      'validation not prevented' => [FALSE],
    ];
  }

  /**
   * Creates a three page webform with the navigation handler.
   *
   * @param bool $forward_navigation
   *   Whether forward navigation is enabled.
   *
   * @return \Drupal\webform\Entity\Webform
   *   The webform.
   */
  protected function createNavigationWebform(bool $forward_navigation): Webform {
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
page_3:
  '#type': webform_wizard_page
  '#title': 'Page three'
  comments:
    '#type': textarea
    '#title': 'Comments'
YAML,
    ]);
    $webform->setSetting('draft_auto_save', TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'forward_navigation', $forward_navigation);
    $webform->save();
    $handler = \Drupal::service('plugin.manager.webform.handler')->createInstance('webform_navigation');
    $handler->setHandlerId('webform_navigation');
    $webform->addWebformHandler($handler);
    return $webform;
  }

  /**
   * Asserts the classes of a page in the progress tracker or bar.
   *
   * @param string $page
   *   The page key.
   * @param string[] $expected
   *   The expected classes.
   * @param string[] $classes
   *   All classes that may be added to the progress pages.
   */
  protected function assertPageClasses(string $page, array $expected, array $classes): void {
    $element = $this->assertSession()->elementExists('css', 'li[data-webform-page="' . $page . '"]');
    $actual = array_intersect(explode(' ', (string) $element->getAttribute('class')), $classes);
    $this->assertEqualsCanonicalizing($expected, array_values($actual), "Classes of page $page");
  }

}
