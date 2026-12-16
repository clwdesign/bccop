<?php

namespace Drupal\bccop_certifications\Verification;

use Drupal\civicrm\Civicrm;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps CiviCRM's "Member verification needed" flag in step with certifications.
 *
 * The BCCOP Certification is the source of truth: an organization needs
 * verification when its certification for the active year has
 * member_verified = FALSE. The flag is copied onto the organization so the
 * CiviCRM "Organization" form can show "Changes verified by" only then.
 */
class VerificationSync {

  public const FLAG_FIELD = 'Organization_Details.Member_verification_needed';
  public const VERIFIED_BY_FIELD = 'Custom_fields.Changes_verified_by';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ConfigFactoryInterface $configFactory,
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
  ) {}

  /**
   * Returns IDs of active-year certifications awaiting member verification.
   *
   * @param int|null $organization_id
   *   Limit to one CiviCRM organization.
   *
   * @return int[]
   *   Certification IDs.
   */
  public function unverifiedCertificationIds(?int $organization_id = NULL): array {
    $query = $this->entityTypeManager->getStorage('bccop_certification')->getQuery()
      ->accessCheck(FALSE)
      ->condition('certification_year', $this->activeYear())
      ->condition('member_verified', FALSE);
    if ($organization_id !== NULL) {
      $query->condition('organization_id', $organization_id);
    }
    return array_map('intval', $query->execute());
  }

  /**
   * Whether an organization's active-year certification awaits verification.
   */
  public function isVerificationNeeded(int $organization_id): bool {
    return $organization_id > 0 && (bool) $this->unverifiedCertificationIds($organization_id);
  }

  /**
   * Copies the flag onto one organization.
   *
   * When the flag turns on, "Changes verified by" is cleared so the member
   * has to verify again.
   */
  public function syncOrganization(int $organization_id): void {
    if ($organization_id < 1) {
      return;
    }
    $this->civicrm->initialize();
    $needed = $this->isVerificationNeeded($organization_id);
    $organization = \Civi\Api4\Contact::get(FALSE)
      ->addSelect(self::FLAG_FIELD)
      ->addWhere('id', '=', $organization_id)
      ->addWhere('contact_type', '=', 'Organization')
      ->execute()
      ->first();
    if ($organization === NULL || (bool) $organization[self::FLAG_FIELD] === $needed) {
      return;
    }
    $values = [self::FLAG_FIELD => $needed];
    if ($needed) {
      $values[self::VERIFIED_BY_FIELD] = '';
    }
    \Civi\Api4\Contact::update(FALSE)
      ->addWhere('id', '=', $organization_id)
      ->setValues($values)
      ->execute();
  }

  /**
   * Re-syncs every affected organization, e.g. after the active year changes.
   */
  public function syncAll(): void {
    $this->civicrm->initialize();
    $organization_ids = [];
    foreach ($this->entityTypeManager->getStorage('bccop_certification')->loadMultiple($this->unverifiedCertificationIds()) as $certification) {
      $organization_ids[] = (int) $certification->get('organization_id')->value;
    }
    // Organizations flagged for an earlier year need clearing.
    $flagged = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere(self::FLAG_FIELD, '=', TRUE)
      ->execute()
      ->column('id');
    foreach (array_unique(array_filter(array_merge($organization_ids, $flagged))) as $organization_id) {
      $this->syncOrganization((int) $organization_id);
    }
  }

  /**
   * Sets member_verified on the organization's active-year certification(s).
   */
  public function markVerified(int $organization_id): void {
    $storage = $this->entityTypeManager->getStorage('bccop_certification');
    foreach ($storage->loadMultiple($this->unverifiedCertificationIds($organization_id)) as $certification) {
      // Saving runs CertificationHooks, which turns the CiviCRM flag off.
      $certification->set('member_verified', TRUE)->save();
    }
  }

  /**
   * The "Active certification year" setting, or the current year.
   */
  protected function activeYear(): int {
    return (int) $this->configFactory->get('bccop_certifications.settings')->get('active_year') ?: (int) date('Y');
  }

}
