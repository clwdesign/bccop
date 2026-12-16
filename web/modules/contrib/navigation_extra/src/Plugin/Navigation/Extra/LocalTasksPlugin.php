<?php

namespace Drupal\navigation_extra\Plugin\Navigation\Extra;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\navigation_extra\Attribute\NavigationExtra;
use Drupal\navigation_extra\NavigationExtraPluginBase;

/**
 * A NavigationExtraPlugin.
 */
#[NavigationExtra(
  id: "local_tasks",
  name: new TranslatableMarkup("Local tasks"),
  description: new TranslatableMarkup("Allows you to put the local tasks of the current route into the navigation bar."),
  weight: 0
)]
class LocalTasksPlugin extends NavigationExtraPluginBase {

  /**
   * {@inheritdoc}
   */
  public function buildConfigForm(array &$form, FormStateInterface $form_state): array {
    $elements = parent::buildConfigForm($form, $form_state);

    // Weight doesn't matter for local tasks settings.
    $elements['weight']['#type'] = 'hidden';
    $elements['weight']['#value'] = 0;

    $elements['info'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [],
      '#value' => $this->t('Important! Once enabled, goto %url and add a "Navigation Extra - Local tasks" block to the navigation area.', [
        '%url' => Link::fromTextAndUrl($this->t('Navigation blocks'), Url::fromUserInput('/admin/config/user-interface/navigation-block'))
          ->toString(),
      ]),
    ];

    return $elements;
  }

}
