<?php

namespace Drupal\Tests\webformnavigation\Functional;

use Drupal\Tests\webform\Functional\WebformBrowserTestBase;

/**
 * Tests that the third-party settings checkboxes store real booleans.
 *
 * Without an #element_validate callback, Form API checkboxes submit the
 * raw '1'/'0' strings as-is.
 *
 * @group webformnavigation
 */
class ThirdPartySettingsBooleanTest extends WebformBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webformnavigation'];

  /**
   * Tests that checking/unchecking the settings stores real booleans.
   */
  public function testCheckboxesCastToBoolean(): void {
    $admin_user = $this->drupalCreateUser(['administer webform']);
    $this->drupalLogin($admin_user);

    $webform = $this->createWebform();
    $settings_path = '/admin/structure/webform/manage/' . $webform->id() . '/settings';

    // Check the boxes and confirm they are stored as TRUE, not '1'.
    $this->drupalGet($settings_path);
    $this->submitForm([
      'third_party_settings[webformnavigation][forward_navigation]' => TRUE,
      'third_party_settings[webformnavigation][prevent_next_validation]' => TRUE,
      'third_party_settings[webformnavigation][single_pass_validation]' => TRUE,
    ], 'Save');

    $webform = $this->reloadWebform($webform->id());
    $this->assertTrue($webform->getThirdPartySetting('webformnavigation', 'forward_navigation'));
    $this->assertTrue($webform->getThirdPartySetting('webformnavigation', 'prevent_next_validation'));
    $this->assertTrue($webform->getThirdPartySetting('webformnavigation', 'single_pass_validation'));

    // Uncheck them and confirm they are stored as FALSE, not '0' or NULL.
    $this->drupalGet($settings_path);
    $this->submitForm([
      'third_party_settings[webformnavigation][forward_navigation]' => FALSE,
      'third_party_settings[webformnavigation][prevent_next_validation]' => FALSE,
      'third_party_settings[webformnavigation][single_pass_validation]' => FALSE,
    ], 'Save');

    $webform = $this->reloadWebform($webform->id());
    $this->assertFalse($webform->getThirdPartySetting('webformnavigation', 'forward_navigation'));
    $this->assertFalse($webform->getThirdPartySetting('webformnavigation', 'prevent_next_validation'));
    $this->assertFalse($webform->getThirdPartySetting('webformnavigation', 'single_pass_validation'));
  }

}
