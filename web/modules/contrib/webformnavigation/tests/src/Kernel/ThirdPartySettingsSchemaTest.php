<?php

namespace Drupal\Tests\webformnavigation\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\webform\Entity\Webform;

/**
 * Tests that the module's config is fully declared in config schema.
 *
 * Covers both the module's own third-party settings and its handler's
 * settings. Kernel and functional tests automatically validate every
 * saved config object against its schema (see
 * \Drupal\Core\Config\Testing\ConfigSchemaChecker), so simply saving
 * config that uses these keys is enough to catch a missing/incomplete
 * schema definition: the save would throw a SchemaIncompleteException
 * before any assertion below even runs.
 *
 * @group webformnavigation
 */
class ThirdPartySettingsSchemaTest extends EntityKernelTestBase {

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
  }

  /**
   * Tests that the additional_error_message third-party setting validates.
   */
  public function testAdditionalErrorMessageSchema(): void {
    $webform = Webform::create(['id' => 'test_error_message']);
    $webform->setThirdPartySetting('webformnavigation', 'additional_error_message', 'A custom error message.');
    // A clean save (no SchemaIncompleteException) is the real assertion
    // here: it proves 'additional_error_message' has a schema definition.
    $webform->save();

    $webform = Webform::load('test_error_message');
    $this->assertSame('A custom error message.', $webform->getThirdPartySetting('webformnavigation', 'additional_error_message'));
  }

  /**
   * Tests that the webform_navigation handler's "debug" setting validates.
   */
  public function testHandlerDebugSettingSchema(): void {
    $handler = \Drupal::service('plugin.manager.webform.handler')->createInstance('webform_navigation');
    $handler->setConfiguration([
      'handler_id' => 'webform_navigation',
      'settings' => ['debug' => TRUE],
    ]);

    $webform = Webform::create(['id' => 'test_handler_debug']);
    // addWebformHandler() saves the webform itself. A clean save (no
    // SchemaIncompleteException) proves the webform.handler.
    // webform_navigation schema, and its "debug" key specifically, are
    // fully declared: handler settings are validated against the dynamic
    // type "webform.handler.[%parent.id]" (see
    // webform.entity.webform.schema.yml), which resolves to
    // "webform.handler.webform_navigation" for this plugin.
    $webform->addWebformHandler($handler);

    $webform = Webform::load('test_handler_debug');
    $saved_handler = $webform->getHandler('webform_navigation');
    $this->assertTrue($saved_handler->getConfiguration()['settings']['debug']);
  }

}
