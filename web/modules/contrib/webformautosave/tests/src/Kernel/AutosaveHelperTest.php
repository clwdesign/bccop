<?php

declare(strict_types=1);

namespace Drupal\Tests\webformautosave\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\user\UserInterface;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webformautosave\AutosaveHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the autosave helper.
 *
 * @coversDefaultClass \Drupal\webformautosave\AutosaveHelper
 * @group webformautosave
 */
#[CoversClass(AutosaveHelper::class)]
#[Group('webformautosave')]
class AutosaveHelperTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['webform', 'webform_submission_log', 'webformautosave'];

  /**
   * The autosave helper.
   *
   * @var \Drupal\webformautosave\AutosaveHelper
   */
  protected AutosaveHelper $helper;

  /**
   * The current user.
   *
   * @var \Drupal\user\UserInterface
   */
  protected UserInterface $user;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('webform', ['webform']);
    $this->installSchema('webform_submission_log', ['webform_submission_log']);
    $this->installEntitySchema('webform_submission');
    $this->installConfig(['webform']);
    $this->user = $this->createUser();
    $this->setCurrentUser($this->user);
    $this->helper = $this->container->get('webformautosave.helper');
  }

  /**
   * Tests that autosave follows the webform setting.
   *
   * @covers ::enableAutosave
   */
  public function testAutosaveSetting(): void {
    $webform = $this->createWebform(['auto_save' => FALSE]);
    $this->assertFalse($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE)));

    $webform = $this->createWebform(['auto_save' => TRUE], [], 'autosave_on');
    $this->assertTrue($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE)));
  }

  /**
   * Tests that autosave is disabled once a submission limit is reached.
   *
   * @param array $settings
   *   The webform limit settings.
   *
   * @covers ::enableAutosave
   *
   * @dataProvider providerLimits
   */
  #[DataProvider('providerLimits')]
  public function testLimits(array $settings): void {
    $webform = $this->createWebform(['auto_save' => TRUE], $settings);
    $this->assertTrue($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE)));

    // Reaching the limit disables autosave for new submissions.
    $existing = $this->createSubmission($webform);
    $this->assertFalse($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE)));

    // Users can still autosave a submission they own, unless the total limit
    // is reached, which closes the webform for everyone.
    $expected = empty($settings['limit_total']) && empty($settings['limit_total_unique']);
    $this->assertSame($expected, $this->helper->enableAutosave($webform, $existing));
  }

  /**
   * Data provider for testLimits().
   *
   * @return array
   *   Test cases.
   */
  public static function providerLimits(): array {
    return [
      'total limit' => [['limit_total' => 1]],
      'unique total limit' => [['limit_total_unique' => TRUE]],
      'user limit' => [['limit_user' => 1]],
    ];
  }

  /**
   * Tests the user limit is counted per user.
   *
   * @covers ::enableAutosave
   */
  public function testUserLimitIsPerUser(): void {
    $webform = $this->createWebform(['auto_save' => TRUE], ['limit_user' => 1]);
    $this->createSubmission($webform);

    $this->setCurrentUser($this->createUser());
    $this->assertTrue($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE)));
  }

  /**
   * Tests the source entity limits.
   *
   * @param string $setting
   *   The source entity limit setting.
   *
   * @covers ::enableAutosave
   *
   * @dataProvider providerSourceEntityLimits
   */
  #[DataProvider('providerSourceEntityLimits')]
  public function testSourceEntityLimits(string $setting): void {
    $webform = $this->createWebform(['auto_save' => TRUE], [$setting => 1]);
    $source = $this->createUser();
    $other_source = $this->createUser();
    $this->createSubmission($webform, TRUE, $source);

    $this->assertFalse($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE, $source)));
    $this->assertTrue($this->helper->enableAutosave($webform, $this->createSubmission($webform, FALSE, $other_source)));
  }

  /**
   * Data provider for testSourceEntityLimits().
   *
   * @return array
   *   Test cases.
   */
  public static function providerSourceEntityLimits(): array {
    return [
      'source entity total limit' => ['entity_limit_total'],
      'source entity user limit' => ['entity_limit_user'],
    ];
  }

  /**
   * Tests getting the first field of the current page.
   *
   * @covers ::getFirstWebformField
   * @covers ::getCurrentFields
   */
  public function testGetFirstWebformField(): void {
    $webform = $this->createWebform(['auto_save' => TRUE]);
    $this->assertSame('first_name', $this->helper->getFirstWebformField($this->createSubmission($webform, FALSE)));

    $wizard = Webform::create([
      'id' => 'autosave_wizard',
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
  favorite_color:
    '#type': textfield
    '#title': 'Favorite color'
YAML,
    ]);
    $wizard->save();
    $submission = $this->createSubmission($wizard, FALSE);
    $submission->setCurrentPage('page_2');
    $this->assertSame('favorite_color', $this->helper->getFirstWebformField($submission));
  }

  /**
   * Creates and saves a single page webform.
   *
   * @param array $third_party_settings
   *   The webformautosave third party settings.
   * @param array $settings
   *   Webform settings.
   * @param string $id
   *   The webform ID.
   *
   * @return \Drupal\webform\WebformInterface
   *   The webform.
   */
  protected function createWebform(array $third_party_settings, array $settings = [], string $id = 'autosave_helper'): WebformInterface {
    $webform = Webform::create([
      'id' => $id,
      'elements' => <<<YAML
first_name:
  '#type': textfield
  '#title': 'First name'
last_name:
  '#type': textfield
  '#title': 'Last name'
YAML,
    ]);
    foreach ($settings as $key => $value) {
      $webform->setSetting($key, $value);
    }
    foreach ($third_party_settings as $key => $value) {
      $webform->setThirdPartySetting('webformautosave', $key, $value);
    }
    $webform->save();
    return $webform;
  }

  /**
   * Creates a submission owned by the current user.
   *
   * @param \Drupal\webform\WebformInterface $webform
   *   The webform.
   * @param bool $save
   *   Whether to save the submission.
   * @param \Drupal\user\UserInterface|null $source_entity
   *   The submission's source entity.
   *
   * @return \Drupal\webform\WebformSubmissionInterface
   *   The submission.
   */
  protected function createSubmission(WebformInterface $webform, bool $save = TRUE, ?UserInterface $source_entity = NULL): WebformSubmissionInterface {
    $values = [
      'webform_id' => $webform->id(),
      'uid' => $this->container->get('current_user')->id(),
    ];
    if ($source_entity) {
      $values['entity_type'] = 'user';
      $values['entity_id'] = $source_entity->id();
    }
    $submission = WebformSubmission::create($values);
    if ($save) {
      $submission->save();
    }
    return $submission;
  }

}
