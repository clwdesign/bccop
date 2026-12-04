<?php

declare(strict_types=1);

namespace Drupal\Tests\webformautosave\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionStorageInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the webform settings changed when autosave is enabled.
 *
 * @see webformautosave_webform_presave()
 *
 * @group webformautosave
 */
#[Group('webformautosave')]
class AutosaveSettingsTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webform_submission_log', 'webformautosave'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['webform']);
  }

  /**
   * Tests the settings forced when autosave or optimistic locking is enabled.
   *
   * @param array $third_party_settings
   *   The webformautosave third party settings.
   * @param bool $expected_submission_log
   *   Whether the submission log is expected to be enabled.
   *
   * @dataProvider providerEnabled
   */
  #[DataProvider('providerEnabled')]
  public function testEnabled(array $third_party_settings, bool $expected_submission_log): void {
    $webform = $this->createWebform($third_party_settings, [
      'draft' => WebformInterface::DRAFT_NONE,
      'purge' => WebformSubmissionStorageInterface::PURGE_NONE,
      'purge_days' => NULL,
      'submission_log' => FALSE,
    ]);

    $this->assertSame(WebformInterface::DRAFT_ALL, $webform->getSetting('draft'));
    $this->assertSame($expected_submission_log, (bool) $webform->getSetting('submission_log'));
    // Purging is never enabled on the site builder's behalf.
    $this->assertSame(WebformSubmissionStorageInterface::PURGE_NONE, $webform->getSetting('purge'));
    $this->assertNull($webform->getSetting('purge_days'));

    // Each changed setting is reported to the user.
    $messages = implode("\n", array_map('strval', $this->container->get('messenger')->messagesByType('status')));
    $this->assertStringContainsString('Drafts have been enabled', $messages);
    if ($expected_submission_log) {
      $this->assertStringContainsString('Submission logging has been enabled', $messages);
    }
    else {
      $this->assertStringNotContainsString('Submission logging has been enabled', $messages);
    }
  }

  /**
   * Data provider for testEnabled().
   *
   * @return array
   *   Test cases.
   */
  public static function providerEnabled(): array {
    return [
      'autosave' => [['auto_save' => TRUE], FALSE],
      'optimistic locking' => [['optimistic_locking' => TRUE], TRUE],
      'both' => [['auto_save' => TRUE, 'optimistic_locking' => TRUE], TRUE],
    ];
  }

  /**
   * Tests that settings already chosen are kept.
   */
  public function testExistingSettingsKept(): void {
    $webform = $this->createWebform(['auto_save' => TRUE], [
      'draft' => WebformInterface::DRAFT_AUTHENTICATED,
      'purge' => WebformSubmissionStorageInterface::PURGE_COMPLETED,
      'purge_days' => 30,
    ]);

    $this->assertSame(WebformInterface::DRAFT_AUTHENTICATED, $webform->getSetting('draft'));
    $this->assertSame(WebformSubmissionStorageInterface::PURGE_COMPLETED, $webform->getSetting('purge'));
    $this->assertSame(30, $webform->getSetting('purge_days'));
    $this->assertEmpty($this->container->get('messenger')->all());
  }

  /**
   * Tests that settings are not reported again when nothing changes.
   */
  public function testResaveIsSilent(): void {
    $webform = $this->createWebform(['optimistic_locking' => TRUE], [
      'draft' => WebformInterface::DRAFT_NONE,
      'submission_log' => FALSE,
    ]);
    $this->container->get('messenger')->deleteAll();

    $webform->save();

    $this->assertEmpty($this->container->get('messenger')->all());
  }

  /**
   * Tests that settings are not changed when nothing is enabled.
   */
  public function testDisabled(): void {
    $webform = $this->createWebform([], [
      'draft' => WebformInterface::DRAFT_NONE,
      'purge' => WebformSubmissionStorageInterface::PURGE_NONE,
      'purge_days' => NULL,
      'submission_log' => FALSE,
    ]);

    $this->assertSame(WebformInterface::DRAFT_NONE, $webform->getSetting('draft'));
    $this->assertSame(WebformSubmissionStorageInterface::PURGE_NONE, $webform->getSetting('purge'));
    $this->assertNull($webform->getSetting('purge_days'));
    $this->assertFalse((bool) $webform->getSetting('submission_log'));
    $this->assertEmpty($this->container->get('messenger')->all());
  }

  /**
   * Tests that settings are changed without a message during config sync.
   */
  public function testConfigSyncIsSilent(): void {
    $webform = Webform::create(['id' => 'autosave_settings']);
    $webform->setSetting('draft', WebformInterface::DRAFT_NONE);
    $webform->setSetting('submission_log', FALSE);
    $webform->setThirdPartySetting('webformautosave', 'optimistic_locking', TRUE);
    $webform->setSyncing(TRUE);
    $webform->save();

    $webform = Webform::load('autosave_settings');
    $this->assertSame(WebformInterface::DRAFT_ALL, $webform->getSetting('draft'));
    $this->assertTrue((bool) $webform->getSetting('submission_log'));
    $this->assertEmpty($this->container->get('messenger')->all());
  }

  /**
   * Creates and saves a webform, then reloads it.
   *
   * @param array $third_party_settings
   *   The webformautosave third party settings.
   * @param array $settings
   *   Webform settings to set before saving.
   *
   * @return \Drupal\webform\WebformInterface
   *   The saved webform.
   */
  protected function createWebform(array $third_party_settings, array $settings): WebformInterface {
    $webform = Webform::create(['id' => 'autosave_settings']);
    foreach ($settings as $key => $value) {
      $webform->setSetting($key, $value);
    }
    foreach ($third_party_settings as $key => $value) {
      $webform->setThirdPartySetting('webformautosave', $key, $value);
    }
    $webform->save();
    return Webform::load('autosave_settings');
  }

}
