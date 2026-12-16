<?php

declare(strict_types=1);

namespace Drupal\navigation_extra\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\navigation_extra\NavigationExtraPluginManagerInterface;
use Drupal\navigation_extra\Plugin\Navigation\Extra\VersionPlugin;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Defines a navigation block to show version information.
 */
#[Block(
  id: 'navigation_extra_version',
  admin_label: new TranslatableMarkup('Version'),
)]
class NavigationExtraVersionBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a new NavigationExtraVersionBlock.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\navigation_extra\NavigationExtraPluginManagerInterface $navigationExtra
   *   The navigation extra plugin handler service.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected NavigationExtraPluginManagerInterface $navigationExtra,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('navigation_extra.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf($this->navigationExtra->isEnabled('version'));
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $plugin = $this->navigationExtra->createInstance('version');
    if (!$plugin instanceof VersionPlugin) {
      return [];
    }

    $title = $plugin->getVersionFormatted();
    $description = $plugin->getVersionFormatted('description') ?: $title;
    $url = clone $plugin->getVersionUrl();
    $url->setOption('attributes', [
      'class' => ['navigation-extra--version-block-link'],
      'title' => $description,
      'aria-label' => $description,
    ]);

    return [
      '#theme' => 'navigation_menu',
      '#menu_name' => 'navigation_extra_version',
      '#title' => $this->t('Version'),
      '#items' => [
        [
          'title' => $title,
          'url' => $url,
          'original_link' => [
            'pluginId' => 'navigation_extra_version',
          ],
          'icon' => [
            'pack_id' => 'navigation_extra',
            'icon_id' => 'version',
            'settings' => [
              'class' => 'toolbar-button__icon',
              'size' => 20,
            ],
          ],
        ],
      ],
    ] + $plugin->getVersionAttachments();
  }

}
