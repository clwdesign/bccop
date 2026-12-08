<?php

namespace Drupal\bccop_webforms\Hook;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\webform\Plugin\WebformHandlerManagerInterface;
use Drupal\webform\WebformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class WebformNavDefaultHooks {

  protected const CATEGORY = 'Member';
  protected const PLUGIN_ID = 'webform_navigation';
  protected const SETTINGS_FILE = __DIR__ . '/../../defaults/member_webform_settings.yml';
  protected const NAVIGATION_SETTINGS_FILE = __DIR__ . '/../../defaults/member_webformnavigation_settings.yml';
  protected const ENTITY_PRINT_SETTINGS_FILE = __DIR__ . '/../../defaults/member_webform_entity_print_settings.yml';

  public function __construct(
    #[Autowire(service: 'plugin.manager.webform.handler')]
    protected WebformHandlerManagerInterface $handlerManager,
  ) {}

  /**
   * Applies the module's default settings to new Member webforms.
   */
  #[Hook('webform_presave')]
  public function applyDefaultSettings(WebformInterface $webform): void {
    if (!$webform->isNew() || $webform->isSyncing() || !$this->inCategory($webform)) {
      return;
    }

    $settings = Yaml::decode(file_get_contents(self::SETTINGS_FILE));
    if (is_array($settings)) {
      $webform->setSettings($settings);
    }

    $navigation_settings = Yaml::decode(file_get_contents(self::NAVIGATION_SETTINGS_FILE));
    if (is_array($navigation_settings)) {
      foreach ($navigation_settings as $key => $value) {
        $webform->setThirdPartySetting('webformnavigation', $key, $value);
      }
    }

    $entity_print_settings = Yaml::decode(file_get_contents(self::ENTITY_PRINT_SETTINGS_FILE));
    if (is_array($entity_print_settings)) {
      foreach ($entity_print_settings as $key => $value) {
        $webform->setThirdPartySetting('webform_entity_print', $key, $value);
      }
    }
  }

  #[Hook('webform_presave')]
  public function addNavigationHandler(WebformInterface $webform): void {
    if ($webform->isSyncing() || !$this->inCategory($webform)) {
      return;
    }

    $handlers = $webform->get('handlers') ?? [];
    foreach ($handlers as $config) {
      if (($config['id'] ?? NULL) === self::PLUGIN_ID) {
        return;
      }
    }

    // Build the full handler config (incl. plugin defaults) without saving.
    $handler = $this->handlerManager->createInstance(self::PLUGIN_ID, [
      'handler_id' => self::PLUGIN_ID,
      'label' => 'Webform Navigation',
      'status' => TRUE,
      'weight' => 0,
      'settings' => [],
    ]);
    $handlers[self::PLUGIN_ID] = $handler->getConfiguration();
    $webform->set('handlers', $handlers);
  }

  protected function inCategory(WebformInterface $webform): bool {
    $categories = (array) ($webform->get('categories') ?? $webform->get('category') ?? []);
    return in_array(
      mb_strtolower(self::CATEGORY),
      array_map('mb_strtolower', $categories),
      TRUE,
    );
  }

}
