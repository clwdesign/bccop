<?php

namespace Drupal\weaver_custom\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hook implementations for weaver_custom.
 */
class WeaverCustomThemeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme($existing, $type, $theme, $path): array {
    return [
      'weaver_icon' => [
        'variables' => [
          'icon' => NULL,
          'attributes' => NULL,
        ],
      ],
    ];
  }

}
