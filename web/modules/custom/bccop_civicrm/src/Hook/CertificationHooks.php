<?php

namespace Drupal\bccop_civicrm\Hook;

use Drupal\bccop_civicrm\Organization\OrganizationService;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * BCCOP Certification display hooks.
 */
class CertificationHooks {

  public function __construct(
    protected OrganizationService $organizationService,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for bccop-certification.html.twig.
   *
   * Adds organizationLink (url, text, icon) on your own certification, or NULL
   * if there's no organization link, and organization: the CiviCRM details of
   * the certification's organization (see OrganizationService::buildData()).
   */
  #[Hook('preprocess_bccop_certification')]
  public function preprocessCertification(array &$variables): void {
    $owner_id = (int) $variables['bccop_certification']->getOwnerId();
    $variables['organizationLink'] = $this->organizationService->buildLink($owner_id);
    $organization_id = (int) $variables['bccop_certification']->get('organization_id')->value;
    $variables['organization'] = $this->organizationService->buildData($organization_id);

    // Differs per viewer; rebuilt when the settings form is saved.
    $variables['#cache']['contexts'][] = 'user';
    $variables['#cache']['tags'][] = 'config:bccop_civicrm.settings';
    // Organization details can change in CiviCRM at any time.
    $variables['#cache']['max-age'] = 0;
  }

}
