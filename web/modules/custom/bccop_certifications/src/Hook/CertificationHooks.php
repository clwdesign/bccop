<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\bccop_certifications\BCCOPCertificationInterface;
use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\civicrm\Civicrm;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Entity hooks for BCCOP Certifications.
 */
class CertificationHooks {

  public function __construct(
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
    protected ConfigFactoryInterface $configFactory,
    protected VerificationSync $verificationSync,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_create() for bccop_certification.
   *
   * New certifications start at the "Active certification year" setting (or
   * the current year if that is empty), unless a year was given.
   */
  #[Hook('bccop_certification_create')]
  public function create(BCCOPCertificationInterface $certification): void {
    if ($certification->get('certification_year')->isEmpty()) {
      $year = (int) $this->configFactory->get('bccop_certifications.settings')->get('active_year');
      $certification->set('certification_year', $year ?: (int) date('Y'));
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for bccop_certification.
   *
   * Names the certification "{organization name} -- {year}", or uses the
   * owner's user ID if there is no organization. Runs on every save, so the
   * name follows changes to the owner, organization or year.
   */
  #[Hook('bccop_certification_presave')]
  public function presave(BCCOPCertificationInterface $certification): void {
    $certification->set('name', sprintf('%s -- %s',
      $this->organizationName((int) $certification->get('organization_id')->value) ?? $certification->getOwnerId() ?? '',
      $certification->get('certification_year')->value,
    ));
  }

  /**
   * Returns a CiviCRM organization's name, or NULL if there is none.
   */
  protected function organizationName(int $contact_id): ?string {
    if (!$contact_id) {
      return NULL;
    }
    $this->civicrm->initialize();
    return \Civi\Api4\Contact::get(FALSE)
      ->addSelect('display_name')
      ->addWhere('id', '=', $contact_id)
      ->execute()
      ->first()['display_name'] ?? NULL;
  }

  /**
   * Implements hook_ENTITY_TYPE_insert/update/delete() for bccop_certification.
   *
   * Copies "verification needed" to the CiviCRM organization (and to the
   * previous organization if a certification was moved).
   */
  #[Hook('bccop_certification_insert')]
  #[Hook('bccop_certification_update')]
  #[Hook('bccop_certification_delete')]
  public function syncVerificationFlag(BCCOPCertificationInterface $certification): void {
    $organization_ids = [(int) $certification->get('organization_id')->value];
    if ($original = $certification->getOriginal()) {
      $organization_ids[] = (int) $original->get('organization_id')->value;
    }
    foreach (array_unique(array_filter($organization_ids)) as $organization_id) {
      $this->verificationSync->syncOrganization($organization_id);
    }
  }

}
