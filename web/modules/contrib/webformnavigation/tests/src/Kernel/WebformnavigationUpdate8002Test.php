<?php

namespace Drupal\Tests\webformnavigation\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\webform\Entity\Webform;

/**
 * Tests webformnavigation_update_8002().
 *
 * Normalizes forward_navigation and prevent_next_validation third-party
 * settings that were stored as non-boolean values on sites that predate
 * the #[element_validate] casting fix.
 *
 * @group webformnavigation
 */
class WebformnavigationUpdate8002Test extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webform_submission_log', 'webformnavigation'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('webform', ['webform']);
    \Drupal::moduleHandler()->loadInclude('webformnavigation', 'install');
  }

  /**
   * Tests that non-boolean values are cast to real booleans.
   */
  public function testNonBooleanValuesAreCast(): void {
    $webform = Webform::create(['id' => 'test_bad_data']);
    // Simulate data saved before the #[element_validate] casting fix
    // existed: Form API checkboxes without a validator submit '1'/0 as-is.
    $webform->setThirdPartySetting('webformnavigation', 'forward_navigation', '1');
    $webform->setThirdPartySetting('webformnavigation', 'prevent_next_validation', 0);
    $webform->save();

    $sandbox = [];
    webformnavigation_update_8002($sandbox);

    $webform = Webform::load('test_bad_data');
    $this->assertTrue($webform->getThirdPartySetting('webformnavigation', 'forward_navigation'));
    $this->assertFalse($webform->getThirdPartySetting('webformnavigation', 'prevent_next_validation'));
  }

  /**
   * Tests that webforms with correctly-typed data are left untouched.
   */
  public function testAlreadyBooleanValuesAreUnchanged(): void {
    $webform = Webform::create(['id' => 'test_good_data']);
    $webform->setThirdPartySetting('webformnavigation', 'forward_navigation', TRUE);
    $webform->setThirdPartySetting('webformnavigation', 'prevent_next_validation', FALSE);
    $webform->save();

    $sandbox = [];
    webformnavigation_update_8002($sandbox);

    $webform = Webform::load('test_good_data');
    $this->assertTrue($webform->getThirdPartySetting('webformnavigation', 'forward_navigation'));
    $this->assertFalse($webform->getThirdPartySetting('webformnavigation', 'prevent_next_validation'));
  }

  /**
   * Tests that webforms without any webformnavigation settings are ignored.
   */
  public function testWebformsWithoutSettingsAreIgnored(): void {
    $webform = Webform::create(['id' => 'test_no_settings']);
    $webform->save();

    $sandbox = [];
    // Should run without error against a webform that never had any
    // webformnavigation third-party settings at all.
    webformnavigation_update_8002($sandbox);

    $webform = Webform::load('test_no_settings');
    $this->assertNull($webform->getThirdPartySetting('webformnavigation', 'forward_navigation'));
    $this->assertNull($webform->getThirdPartySetting('webformnavigation', 'prevent_next_validation'));
  }

}
