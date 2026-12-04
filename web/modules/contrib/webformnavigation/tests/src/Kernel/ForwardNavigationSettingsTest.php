<?php

declare(strict_types=1);

namespace Drupal\Tests\webformnavigation\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\webform\Entity\Webform;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionStorageInterface;

/**
 * Tests the webform settings changed when forward navigation is enabled.
 *
 * @see webformnavigation_webform_presave()
 *
 * @group webformnavigation
 */
class ForwardNavigationSettingsTest extends EntityKernelTestBase {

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
    $this->installConfig(['webform']);
  }

  /**
   * Tests the settings forced when forward navigation is enabled.
   *
   * @param string $purge
   *   The purge setting before the webform is saved.
   * @param string $expected_purge
   *   The purge setting after the webform is saved.
   *
   * @dataProvider providerForwardNavigationSettings
   */
  public function testForwardNavigationSettings(string $purge, string $expected_purge): void {
    $webform = $this->createWebform(TRUE, [
      'draft' => WebformInterface::DRAFT_NONE,
      'purge' => $purge,
      'purge_days' => NULL,
      'wizard_progress_link' => FALSE,
    ]);

    $this->assertSame(WebformInterface::DRAFT_ALL, $webform->getSetting('draft'));
    $this->assertSame($expected_purge, $webform->getSetting('purge'));
    $this->assertSame(365, $webform->getSetting('purge_days'));
    $this->assertTrue($webform->getSetting('wizard_progress_link'));
  }

  /**
   * Data provider for testForwardNavigationSettings().
   *
   * @return array
   *   Test cases.
   */
  public static function providerForwardNavigationSettings(): array {
    return [
      'no purge' => [
        WebformSubmissionStorageInterface::PURGE_NONE,
        WebformSubmissionStorageInterface::PURGE_DRAFT,
      ],
      'purge drafts' => [
        WebformSubmissionStorageInterface::PURGE_DRAFT,
        WebformSubmissionStorageInterface::PURGE_DRAFT,
      ],
      'purge completed' => [
        WebformSubmissionStorageInterface::PURGE_COMPLETED,
        WebformSubmissionStorageInterface::PURGE_ALL,
      ],
    ];
  }

  /**
   * Tests that an existing purge time frame is kept.
   */
  public function testPurgeDaysKept(): void {
    $webform = $this->createWebform(TRUE, ['purge_days' => 30]);
    $this->assertSame(30, $webform->getSetting('purge_days'));
  }

  /**
   * Tests that settings are not changed without forward navigation.
   */
  public function testSettingsUnchangedWithoutForwardNavigation(): void {
    $webform = $this->createWebform(FALSE, [
      'draft' => WebformInterface::DRAFT_NONE,
      'purge' => WebformSubmissionStorageInterface::PURGE_NONE,
      'purge_days' => NULL,
      'wizard_progress_link' => FALSE,
    ]);

    $this->assertSame(WebformInterface::DRAFT_NONE, $webform->getSetting('draft'));
    $this->assertSame(WebformSubmissionStorageInterface::PURGE_NONE, $webform->getSetting('purge'));
    $this->assertNull($webform->getSetting('purge_days'));
    $this->assertFalse($webform->getSetting('wizard_progress_link'));
  }

  /**
   * Creates and saves a webform, then reloads it.
   *
   * @param bool $forward_navigation
   *   Whether forward navigation is enabled.
   * @param array $settings
   *   Webform settings to set before saving.
   *
   * @return \Drupal\webform\WebformInterface
   *   The saved webform.
   */
  protected function createWebform(bool $forward_navigation, array $settings): WebformInterface {
    $webform = Webform::create(['id' => 'navigation_settings']);
    foreach ($settings as $key => $value) {
      $webform->setSetting($key, $value);
    }
    $webform->setThirdPartySetting('webformnavigation', 'forward_navigation', $forward_navigation);
    $webform->save();
    return Webform::load('navigation_settings');
  }

}
