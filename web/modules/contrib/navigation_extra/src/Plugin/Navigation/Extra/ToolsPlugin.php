<?php

namespace Drupal\navigation_extra\Plugin\Navigation\Extra;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\navigation_extra\Attribute\NavigationExtra;
use Drupal\navigation_extra\NavigationExtraPluginBase;

/**
 * Manages development and administration tool links.
 */
#[NavigationExtra(
  id: "tools",
  name: new TranslatableMarkup("Tools"),
  description: new TranslatableMarkup("Manages development and administration tool links."),
  weight: 0
)]
class ToolsPlugin extends NavigationExtraPluginBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigForm(array &$form, FormStateInterface $form_state): array {
    $elements = parent::buildConfigForm($form, $form_state);

    // Weight doesn't matter for common settings.
    $elements['weight']['#type'] = 'hidden';
    $elements['weight']['#value'] = 0;

    $elements['info'] = [
      '#type' => 'item',
      '#markup' => <<<HTML
        <div class="navigation-extra-info">
          This plugin supports altering the location of the links provided by <a href="https://www.drupal.org/project/navigation_extra_tools">navigation_extra_tools</a> and or
          <a href="https://www.drupal.org/project/devel">devel</a>.
        </div>
      HTML,
    ];

    if ($this->moduleHandler->moduleExists('devel')) {
      $elements['devel'] = [
        '#type' => 'details',
        '#title' => $this->t('Devel'),
      ];

      $options = [
        '' => $this->t('Hide'),
        'admin' => $this->t('Development'),
      ];

      if ($this->moduleHandler->moduleExists('navigation_extra_tools')) {
        $options['navigation_extra_tools'] = $this->t('Tools');
      }

      $elements['devel']['position'] = [
        '#type' => 'select',
        '#options' => $options,
        '#title' => $this->t('Position'),
        '#description' => $this->t('Place the devel links in the desired navigational section.'),
        '#default_value' => $this->config->get("plugins.tools.devel.position") ?? '',
      ];
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function alterDiscoveredMenuLinks(array &$links): void {
    if ($this->moduleHandler->moduleExists('devel')) {
      $this->alterDiscoveredMenuLinksDevel($links);
    }
  }

  /**
   * Alter discovered menu links for Devel.
   *
   * @param array $links
   *   The links array.
   */
  public function alterDiscoveredMenuLinksDevel(array &$links): void {

    if (!$this->moduleHandler->moduleExists('devel')) {
      return;
    }

    switch ($this->config->get("plugins.tools.devel.position")) {
      case 'admin':

        if ($this->moduleHandler->moduleExists('navigation_extra_tools')) {
          // Remove the development menu item navigation_extra_tools had
          // generated to a top level item in the admin menu.
          $this->removeLink('navigation_extra_tools.extra_links:devel', $links);
        }

        // Copy the base devel menu link item as the root.
        $this->addLink('navigation.development', [
          'weight' => -100,
          'title' => $this->t('Development'),
          'menu_name' => 'admin',
          'parent' => 'system.admin',
          'provider' => 'navigation_extra',
          'options' => [
            'icon' => $this->getResolvedIcon([
              'pack_id' => 'navigation_extra',
              'icon_id' => 'development',
              'settings' => [
                'class' => 'toolbar-button__icon',
                'size' => 20,
              ],
            ]),
            'attributes' => [
              'class' => [
                'navigation-extra--development',
              ],
            ],
          ],
        ] + ($links['devel.admin_settings'] ?? []), $links);

        // Move all items of devel to the a new parent menu.
        foreach ($links as $id => &$link) {
          if (str_starts_with($id, 'devel')) {
            if ('devel' == ($link['menu_name'] ?? '')) {
              $parts = explode('.', $id);
              $this->addLink('navigation.development.' . $parts[1], [
                'menu_name' => 'admin',
                'parent' => 'navigation.development',
                'provider' => 'navigation_extra',
              ] + ($links[$id] ?? []), $links);
            }
          }
        }

        break;

      case 'navigation_extra_tools':
        // Do nothing, if navigation_extra_tools is enabled, it will add the
        // devel links by its own.
        break;

      case '':
      default:
        if (!$this->moduleHandler->moduleExists('navigation_extra_tools')) {
          // Do nothing, devel by itself does not create menu items in
          // navigation menus. It only creates a top bar menu (which we leave
          // intact).
          return;
        }

        // The navigation_extra_tools module adds a "Development" menu item if
        // the devel module is enabled. Using this options we can remove those
        // again.
        $this->removeLink('navigation_extra_tools.extra_links:devel', $links);

        break;
    }
  }

}
