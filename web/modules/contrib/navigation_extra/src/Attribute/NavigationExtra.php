<?php

namespace Drupal\navigation_extra\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a Navigation Extra type attribute for plugin discovery.
 *
 * Navigation extra classes define navigation extensions the core navigation
 * module. Each plugin can be used to modify the navigation system.
 *
 * @see \Drupal\navigation_extra\NavigationExtraPluginBase
 *
 * @ingroup navigation_extra
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class NavigationExtra extends Plugin {

  /**
   * Constructs a Navigation Extra attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $name
   *   The name for the plugin tab in the settings.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   The description for the plugin tab in the settings.
   * @param int|null $weight
   *   Whether search results should be displayed in admin theme or not.
   * @param string|null $entity_type
   *   (optional) The entity type this plugin works with.
   * @param array|null $dependencies
   *   (optional) Extra dependencies this plugin relies on in order to work.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    string $id,
    public readonly ?TranslatableMarkup $name = NULL,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly ?int $weight = 0,
    public readonly ?string $entity_type = '',
    public ?array $dependencies = [],
    ?string $deriver = NULL,
  ) {
    parent::__construct($id, $deriver);
  }

}
