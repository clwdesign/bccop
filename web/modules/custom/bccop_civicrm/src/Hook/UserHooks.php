<?php

namespace Drupal\bccop_civicrm\Hook;

use Drupal\bccop_civicrm\Organization\OrganizationLinkBuilder;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * User display hooks for BCCOP.
 */
class UserHooks {

  public function __construct(
    protected OrganizationLinkBuilder $organizationLinkBuilder,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for user.html.twig.
   *
   * Gives full user pages an organization_link variable (url, text, icon) for
   * the theme's "Edit organization" button, or NULL if there's no button.
   */
  #[Hook('preprocess_user')]
  public function preprocessUser(array &$variables): void {
    if (($variables['elements']['#view_mode'] ?? '') !== 'full') {
      return;
    }
    $variables['organization_link'] = $this->organizationLinkBuilder->build((int) $variables['user']->id());

    // Differs per viewer (own profile, permissions); rebuilt when the
    // settings form is saved.
    $variables['#cache']['contexts'][] = 'user';
    $variables['#cache']['tags'][] = 'config:bccop_civicrm.settings';
  }

}
