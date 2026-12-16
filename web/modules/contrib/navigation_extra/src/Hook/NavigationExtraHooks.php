<?php

namespace Drupal\navigation_extra\Hook;

use Drupal\Component\Plugin\PluginBase;
use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Config\Action\ConfigActionManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\navigation\NavigationRenderer;
use Drupal\navigation\Plugin\SectionStorage\NavigationSectionStorage;
use Drupal\navigation_extra\NavigationExtraPluginManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for navigation_extra.
 */
class NavigationExtraHooks {

  public function __construct(
    protected NavigationExtraPluginManagerInterface $navigationExtraManager,
    protected ConfigFactoryInterface $configFactory,
    protected ModuleHandlerInterface $moduleHandler,
    protected AccountInterface $currentUser,
    protected NavigationRenderer $navigationRenderer,
    #[Autowire('@plugin.manager.config_action')]
    protected ConfigActionManager $configActionManager,
    #[Autowire('@plugin.manager.top_bar_item')]
    protected $topBarItemManager = NULL,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.navigation_extra') {
      $output = '<h3>' . t('About') . '</h3>';
      $output .= '<p>' . t('The Navigation extra module provides extra settings for the sidebar navigation.') . '</p>';
      $output .= '<p>' . t('For more information, see the <a href=":docs">online documentation for the Navigation extra module</a>.', [
        ':docs' => 'https://www.drupal.org/project/navigation_extra',
      ]) . '</p>';
      return $output;
    }
    return '';
  }

  /**
   * Implements hook_plugin_filter_block__layout_builder_alter().
   */
  #[Hook('plugin_filter_block__layout_builder_alter')]
  public function pluginFilterBlockLayoutBuilderAlter(array &$definitions, array $extra): void {
    if (($extra['section_storage'] ?? NULL) instanceof NavigationSectionStorage) {
      $navigation_safe = [
        'navigation_extra_local_tasks',
        'navigation_extra_version',
      ];

      if ($this->navigationExtraManager->isEnabled('blocks')) {
        $config = $this->configFactory->get('navigation_extra.settings');
        $block_list = explode("\n", $config->get("plugins.blocks.navigation_safe_block_ids") ?? '');
        $navigation_safe = array_filter(array_unique(array_merge(
          $navigation_safe,
          $block_list
        )));
      }

      $safe_definitions = array_filter($definitions, static function (array $definition, string $plugin_id) use ($navigation_safe): bool {
        [$base_plugin_id] = explode(PluginBase::DERIVATIVE_SEPARATOR, $plugin_id);
        return in_array($base_plugin_id, $navigation_safe, TRUE);
      }, ARRAY_FILTER_USE_BOTH);

      DeprecationHelper::backwardsCompatibleCall(
        currentVersion: \Drupal::VERSION,
        deprecatedVersion: '11.1',
        currentCallable: function () use (&$definitions, $extra) {
          if (class_exists('\Drupal\navigation\Hook\NavigationHooks')) {
            // phpcs:ignore Drupal.Classes.FullyQualifiedNamespace.UseStatementMissing
            $navigation_hooks = new \Drupal\navigation\Hook\NavigationHooks(
              $this->moduleHandler,
              $this->currentUser,
              $this->navigationRenderer,
              $this->configActionManager,
              $this->topBarItemManager,
            );
            $navigation_hooks->pluginFilterLayoutLayoutBuilderAlter($definitions, $extra);
          }
        },
        deprecatedCallable: function () use (&$definitions, $extra) {
          DeprecationHelper::backwardsCompatibleCall(
            currentVersion: '11.1',
            deprecatedVersion: '10.3',
            currentCallable: function () use (&$definitions, $extra) {
              if (class_exists('\Drupal\navigation\Hook\NavigationHooks')) {
                // phpcs:ignore Drupal.Classes.FullyQualifiedNamespace.UseStatementMissing
                $navigation_hooks = new \Drupal\navigation\Hook\NavigationHooks(
                  $this->moduleHandler,
                  $this->currentUser,
                  $this->navigationRenderer,
                  $this->configActionManager,
                  $this->topBarItemManager,
                );
                $navigation_hooks->pluginFilterLayoutLayoutBuilderAlter($definitions, $extra);
              }
            },
            deprecatedCallable: function () use (&$definitions, $extra) {
              if (function_exists('navigation_plugin_filter_block__layout_builder_alter')) {
                navigation_plugin_filter_block__layout_builder_alter($definitions, $extra);
              }
            },
          );
        },
      );

      $definitions += $safe_definitions;
    }
  }

  /**
   * Implements hook_block_alter().
   */
  #[Hook('block_alter')]
  public function blockAlter(&$definitions): void {
    $hidden = [
      'navigation_extra_local_tasks',
    ];

    $config = $this->configFactory->get('navigation_extra.settings');

    if ($this->navigationExtraManager->isEnabled('blocks')) {
      $hidden += explode("\n", $config->get("plugins.blocks.hidden_navigation_safe_block_ids") ?? '');
    }

    foreach ($hidden as $block_id) {
      if (isset($definitions[$block_id])) {
        $definitions[$block_id]['_block_ui_hidden'] = TRUE;
      }
    }

    foreach ($definitions as $block_id => &$definition) {
      if (!str_starts_with($block_id, 'navigation_menu')) {
        continue;
      }
      $definition['class'] = 'Drupal\navigation_extra\Plugin\Block\NavigationMenuBlockOverride';
    }
  }

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$page): void {
    $this->navigationExtraManager->pageAttachments($page);
  }

  /**
   * Implements hook_menu_links_discovered_alter().
   */
  #[Hook('menu_links_discovered_alter')]
  public function menuLinksDiscoveredAlter(&$links): void {
    $this->navigationExtraManager->menuLinksDiscoveredAlter($links);
  }

  /**
   * Implements hook_preprocess_menu().
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(&$variables): void {
    $this->navigationExtraManager->preprocessMenu($variables);
  }

  /**
   * Implements hook_element_info_alter().
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(&$types): void {
    if (isset($types['view']['#pre_render'])) {
      array_unshift($types['view']['#pre_render'], [
        'Drupal\navigation_extra\AlternativeContentView',
        'preRender',
      ]);
    }
  }

}
