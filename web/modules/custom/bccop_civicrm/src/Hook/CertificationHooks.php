<?php

namespace Drupal\bccop_civicrm\Hook;

use Drupal\bccop_civicrm\Organization\OrganizationLinkBuilder;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * BCCOP Certification display hooks.
 */
class CertificationHooks {

  public function __construct(
    protected OrganizationLinkBuilder $organizationLinkBuilder,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for bccop-certification.html.twig.
   *
   * Adds organizationLink (url, text, icon) on your own certification, or NULL
   * if there's no organization link.
   */
  #[Hook('preprocess_bccop_certification')]
  public function preprocessCertification(array &$variables): void {
    $owner_id = (int) $variables['bccop_certification']->getOwnerId();
    $variables['organizationLink'] = $this->organizationLinkBuilder->build($owner_id);

    // Differs per viewer; rebuilt when the settings form is saved.
    $variables['#cache']['contexts'][] = 'user';
    $variables['#cache']['tags'][] = 'config:bccop_civicrm.settings';
  }

}
