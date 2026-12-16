<?php

namespace Drupal\navigation_extra\Plugin\Navigation\Extra;

use Drupal\Core\Template\Attribute;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\navigation_extra\Attribute\NavigationExtra;
use Drupal\navigation_extra\NavigationExtraPluginBase;

/**
 * An NavigationExtraPlugin for content navigation links.
 */
#[NavigationExtra(
  id: "content",
  name: new TranslatableMarkup("Content"),
  description: new TranslatableMarkup("Provides navigation links for content."),
  weight: 1,
  entity_type: "node_type",
  dependencies: [
    "node",
  ]
)]
class ContentPlugin extends NavigationExtraPluginBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigForm(array &$form, FormStateInterface $form_state): array {
    $elements = parent::buildConfigForm($form, $form_state);

    $elements += $this->buildConfigFormRecentItems($form, $form_state);
    $elements += $this->buildConfigFormCreateItems($form, $form_state);

    return $elements;
  }

  /**
   * Add config fields to a plugin config form when it is using recent items.
   *
   * @param array $form
   *   The complete config form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array
   *   An array of elements for configuring the recent items.
   */
  protected function buildConfigFormRecentItems(array &$form, FormStateInterface $form_state): array {

    $elements = [];

    $elements['recent_items'] = [
      '#type' => 'details',
      '#title' => $this->t('Recent content'),
    ];

    $elements['recent_items']['number_of_items'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Number of items'),
      '#description' => $this->t('The amount of items to show. Set to 0 or leave empty to disable recent items.'),
      '#default_value' => $this->config->get('plugins.content.recent_items.number_of_items') ?? 5,
    ];

    $elements['recent_items']['hide_empty_list'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide empty list'),
      '#description' => $this->t('Hide recent content list if non are available.'),
      '#default_value' => $this->config->get('plugins.content.recent_items.hide_empty_list') ?? FALSE,
    ];

    $elements['recent_items']['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Items to show'),
      '#description' => $this->t('Show the most recently updated content for all users or only content created or updated by the current user.'),
      '#options' => [
        'global' => $this->t('Most recently updated content'),
        'current_user' => $this->t("Current user's recently updated content"),
      ],
      '#default_value' => $this->config->get('plugins.content.recent_items.mode') ?? 'global',
    ];

    $recent_items_link_options = [
      'default' => $this->t('Edit form'),
      'view' => $this->t('View'),
    ];

    // Add Layout Builder option only if layout builder is enabled.
    if ($this->moduleHandler->moduleExists('layout_builder')) {
      $recent_items_link_options['layout_builder'] = $this->t('Layout Builder');
    }

    $elements['recent_items']['link'] = [
      '#type' => 'radios',
      '#title' => $this->t('Link'),
      '#description' => $this->t('Choose where recent items should be linked to.'),
      '#options' => $recent_items_link_options,
      '#default_value' => $this->config->get('plugins.content.recent_items.link') ?? 'default',
    ];

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function alterDiscoveredMenuLinks(array &$links): void {

    // Create the root element if it does not exist.
    $this->addLink('navigation.content', [
      'route_name' => 'view.content.page_1',
      'title' => $this->t('Content'),
      'weight' => $this->config->get("plugins.content.weight") ?? 0,
      'options' => [
        'icon' => $this->getResolvedIcon($this->getDefaultNavigationIcon('navigation.content')),
        'attributes' => [
          'class' => [
            'navigation-extra--content',
          ],
        ],
      ],
    ] + ($links['navigation.content'] ?? []), $links);

    // Create the collections.
    $this->addCollectionLinks(
      'navigation.content',
      fn($collection) => ([
        'route_name' => 'view.content.page_1',
        'route_parameters' => [
          'collection' => $collection['id'],
        ],
      ]),
      $links
    );

    $this->addItemLinks(
      'navigation.content',
      'node_type',
      fn($item) => ([
        'route_name' => 'view.content.page_1',
        'route_parameters' => [
          'type' => $item->id(),
        ],
      ]),
      $links
    );

    $this->addCreateEntityLinks(
      'navigation.content',
      'node.add_page',
      'node.add',
      'node_type',
      $links
    );

    // $this->createItemRecentContentLinks('node');
  }

  /**
   * {@inheritdoc}
   */
  public function needsMenuLinkRebuild(EntityInterface $entity): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return (int) $this->config->get('plugins.content.recent_items.number_of_items') > 0 ? ['node_list'] : [];
  }

  /**
   * {@inheritdoc}
   */
  public function preprocessMenu(array &$variables): void {
    parent::preprocessMenu($variables);

    if (($variables['menu_name'] ?? '') !== 'content') {
      return;
    }

    $limit = (int) $this->config->get('plugins.content.recent_items.number_of_items');
    if ($limit < 1) {
      return;
    }

    $mode = $this->config->get('plugins.content.recent_items.mode') ?? 'global';
    $cacheability = (new CacheableMetadata())
      ->addCacheableDependency($this->config)
      ->addCacheContexts(['user.permissions', 'user.node_grants:view']);

    if ($mode === 'current_user') {
      $cacheability->addCacheContexts(['user']);
    }
    $cacheability->addCacheTags(['node_list']);

    $this->addRecentItems($variables['items'], $limit, $mode, $cacheability);
    $cacheability->applyTo($variables);
  }

  /**
   * Adds recent nodes below each content-type menu item.
   */
  protected function addRecentItems(array &$items, int $limit, string $mode, CacheableMetadata $cacheability): void {
    foreach ($items as $menu_id => &$item) {
      $parameters = $item['url'] instanceof Url ? $item['url']->getRouteParameters() : [];
      $bundle = $parameters['type'] ?? NULL;
      if (
        empty($item['navigation_extra_overview'])
        && is_string($bundle)
        && $bundle !== ''
      ) {
        $recent_nodes = $this->getRecentNodes($bundle, $limit, $mode);
        if ($recent_nodes) {
          $recent_items = [
            'title' => $this->t('Recent content'),
            'url' => Url::fromRoute('<nolink>', [], [
              'attributes' => [
                'class' => ['navigation-extra--recent-items'],
              ],
            ]),
            'attributes' => new Attribute([
              'class' => ['navigation-extra--recent-items'],
            ]),
            'below' => [],
            'is_expanded' => TRUE,
            'is_collapsed' => FALSE,
            'in_active_trail' => FALSE,
          ];

          foreach ($recent_nodes as $node) {
            $cacheability->addCacheableDependency($node);
            $recent_items['below']['navigation_extra.recent.' . $node->id()] = [
              'title' => $node->label(),
              'url' => $this->getRecentItemUrl($node),
              'attributes' => new Attribute(),
              'below' => [],
              'is_expanded' => FALSE,
              'is_collapsed' => FALSE,
              'in_active_trail' => FALSE,
            ];
          }

          $item['below']['navigation_extra.recent.' . $bundle] = $recent_items;
        }
      }

      if (!empty($item['below'])) {
        $this->addRecentItems($item['below'], $limit, $mode, $cacheability);
      }
    }
    unset($item);
  }

  /**
   * Gets the most recent accessible nodes for a content type.
   */
  protected function getRecentNodes(string $bundle, int $limit, string $mode): array {
    $node_storage = $this->entityTypeManager->getStorage('node');
    $query = $node_storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundle)
      ->condition('status', 1)
      ->sort('changed', 'DESC')
      ->sort('nid', 'DESC')
      ->range(0, $limit);

    if ($mode === 'current_user') {
      $query->condition('uid', $this->currentUser->id());
    }
    $ids = $query->execute();

    $nodes = [];
    foreach ($node_storage->loadMultiple($ids) as $node) {
      if ($node->bundle() === $bundle && $node->access('view', $this->currentUser)) {
        $nodes[] = $node;
      }
      if (count($nodes) === $limit) {
        break;
      }
    }

    return $nodes;
  }

  /**
   * Gets the configured destination for a recent node.
   */
  protected function getRecentItemUrl(EntityInterface $node): Url {
    return match ($this->config->get('plugins.content.recent_items.link')) {
      'view' => $node->toUrl(),
      'layout_builder' => Url::fromRoute('layout_builder.overrides.node.view', ['node' => $node->id()]),
      default => $node->toUrl('edit-form'),
    };
  }

}
