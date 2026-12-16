<?php

namespace Drupal\navigation_extra\Plugin\Block;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\LocalTaskManagerInterface;
use Drupal\Core\Menu\Plugin\Block\LocalTasksBlock;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\navigation_extra\NavigationExtraPluginManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines a local tasks navigation block class.
 */
#[Block(
  id: 'navigation_extra_local_tasks',
  admin_label: new TranslatableMarkup('Local Tasks'),
)]
class NavigationExtraLocalTasksBlock extends LocalTasksBlock implements ContainerFactoryPluginInterface {

  /**
   * Constructs a new NavigationLocalTasksBlock.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Menu\LocalTaskManagerInterface $local_task_manager
   *   The local task manager.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The route match.
   * @param \Drupal\navigation_extra\NavigationExtraPluginManagerInterface $navigationExtra
   *   The navigation extra plugin handler service.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler service.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    LocalTaskManagerInterface $local_task_manager,
    RouteMatchInterface $route_match,
    protected NavigationExtraPluginManagerInterface $navigationExtra,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $local_task_manager, $route_match);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('plugin.manager.menu.local_task'),
      $container->get('current_route_match'),
      $container->get('navigation_extra.manager'),
      $container->get('module_handler')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf($this->navigationExtra->isEnabled('local_tasks'));
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);

    if (navigation_extra__support_icon_selection()) {
      $icon_value = $this->configuration['icon'] ?? [];
      $form['icon'] = [
        '#type' => 'icon_autocomplete',
        '#title' => $this->t('Icon'),
        '#default_value' => $icon_value['target_id'] ?? '',
        '#return_id' => TRUE,
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    // Process the block's submission handling if no errors occurred only.
    if (!$form_state->getErrors()) {
      if (navigation_extra__support_icon_selection()) {
        $this->configuration['icon'] = $form_state->getValue('icon');
      }
    }

    parent::submitConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $build = parent::build();

    // Transform the build tabs into usable navigation links.
    if (empty($build['#primary'])) {
      return [
        '#cache' => $build['#cache'],
      ];
    }

    // Sort the links by their weight.
    uasort($build['#primary'], [
      'Drupal\Component\Utility\SortArray',
      'sortByWeightProperty',
    ]);

    $local_task_links = [];
    foreach ($build['#primary'] as $primary_plugin_id => $primary_link) {

      if (($primary_link['#access'] instanceof AccessResult && !$primary_link['#access']->isAllowed()) || !$primary_link['#access']) {
        continue;
      }
      $local_task_link = $this->buildNavigationLocalTaskLink($primary_link, $primary_plugin_id);

      // On the active tab, put the secondary level below if available.
      if ($primary_link['#active'] && !empty($build['#secondary'])) {
        uasort($build['#secondary'], [
          'Drupal\Component\Utility\SortArray',
          'sortByWeightProperty',
        ]);

        foreach ($build['#secondary'] as $secondary_plugin_id => $secondary_link) {
          if (($secondary_link['#access'] instanceof AccessResult && !$secondary_link['#access']->isAllowed()) || !$secondary_link['#access']) {
            continue;
          }
          $local_task_link['below'][] = $this->buildNavigationLocalTaskLink($secondary_link, $secondary_plugin_id);
        }
      }

      $local_task_links[] = $local_task_link;
    }

    $label = $this->configuration['label'] ?? $this->t('Local Tasks');

    if (navigation_extra__support_icon_selection()) {
      $icon_value = $this->configuration['icon'] ?? [];
      if (is_array($icon_value) && isset($icon_value['target_id'])) {
        [$icon_pack, $icon] = explode(':', $icon_value['target_id']);
      }
    }

    $local_task_items = [
      [
        'title' => $label,
        'class' => 'navigation-local-tasks',
        'original_link' => [
          'pluginId' => 'navigation_extra_local_tasks',
        ],
        'icon' => [
          'pack_id' => $icon_pack ?? 'navigation_extra',
          'icon_id' => $icon ?? 'local-tasks',
          'settings' => [
            'class' => 'toolbar-button__icon',
            'size' => 20,
          ],
        ],
        'below' => $local_task_links,
      ],
    ];

    return [
      '#theme' => 'navigation_menu',
      '#menu_name' => 'local_tasks',
      '#title' => $label,
      '#items' => $local_task_items,
      '#cache' => $build['#cache'],
    ];
  }

  /**
   * Normalizes a local task into the structure expected by navigation_menu.
   *
   * @param array $local_task
   *   The local task render array.
   * @param string $plugin_id
   *   The local task plugin ID.
   *
   * @return array
   *   A navigation menu item definition.
   */
  protected function buildNavigationLocalTaskLink(array $local_task, string $plugin_id): array {
    $local_task_link = $local_task['#link'];
    $url = clone $local_task_link['url'];
    $localized_options = $local_task_link['localized_options'] ?? [];
    $localized_options['set_active_class'] = TRUE;

    if (!empty($local_task['#active'])) {
      $localized_options = NestedArray::mergeDeep($localized_options, [
        'attributes' => [
          'class' => ['is-active'],
          'aria-current' => 'page',
        ],
      ]);
    }

    $url->setOptions(NestedArray::mergeDeep($url->getOptions(), $localized_options));
    $local_task_link['url'] = $url;
    $local_task_link['original_link'] = [
      'pluginId' => $plugin_id,
    ];
    unset($local_task_link['localized_options']);

    return $local_task_link;
  }

}
