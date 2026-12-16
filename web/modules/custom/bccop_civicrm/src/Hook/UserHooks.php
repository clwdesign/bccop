<?php

namespace Drupal\bccop_civicrm\Hook;

use Drupal\bccop_civicrm\Organization\OrganizationLinkBuilder;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * User display hooks for BCCOP.
 */
class UserHooks {

  /**
   * Implements hook_preprocess_HOOK() for user.html.twig.
   *
   * Adds a placeholder for the "Edit organization" link on full user pages.
   * The link is built late, for the current user, by OrganizationLinkBuilder.
   */
  #[Hook('preprocess_user')]
  public function preprocessUser(array &$variables): void {
    if (($variables['elements']['#view_mode'] ?? '') !== 'full') {
      return;
    }
    $variables['organization_link'] = [
      '#lazy_builder' => [OrganizationLinkBuilder::class . ':build', [(int) $variables['user']->id()]],
      '#create_placeholder' => TRUE,
    ];
  }

}
