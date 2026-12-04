<?php

namespace Drupal\bccop_webforms\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\webform\Plugin\WebformHandlerManagerInterface;
use Drupal\webform\WebformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class WebformNavDefaultHooks {

  protected const CATEGORY = 'Member';
  protected const PLUGIN_ID = 'webform_navigation';

  public function __construct(
    #[Autowire(service: 'plugin.manager.webform.handler')]
    protected WebformHandlerManagerInterface $handlerManager,
  ) {}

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
