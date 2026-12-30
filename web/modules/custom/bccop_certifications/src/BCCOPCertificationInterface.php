<?php

namespace Drupal\bccop_certifications;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\user\EntityOwnerInterface;
use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface defining a BCCOPCertification entity.
 * @ingroup bccop_certification
 */
interface BCCOPCertificationInterface extends ContentEntityInterface, EntityOwnerInterface, EntityChangedInterface {

  /**
   * Finds another certification with the same owner and year.
   *
   * @return int|null
   *   The other certification's ID, or NULL if there is none.
   */
  public function findOwnerYearDuplicate(): ?int;

  /**
   * Whether members have forms access on this certification.
   */
  public function hasFormsAccess(): bool;

  /**
   * Whether the member still has to verify their profile.
   */
  public function needsMemberVerification(): bool;

  /**
   * Whether the member can work on their forms: verified, not yet submitted.
   */
  public function isReadyForForms(): bool;

  /**
   * Whether this certification is unavailable to members right now.
   *
   * @param int $active_year
   *   The "Active certification year" setting.
   */
  public function isUnavailable(int $active_year): bool;

  /**
   * Returns the status values the theme uses (Twig names).
   *
   * @param int $active_year
   *   The "Active certification year" setting.
   *
   * @return bool[]
   *   formsAccess, certificationUnavailable (takes priority),
   *   profileVerificationNeeded and certificationAccess.
   */
  public function statusFlags(int $active_year): array;

  /**
   * Returns the published Webform pages for each form section.
   *
   * @return array
   *   field_bccop_form_section key => list of url and title, sorted by title.
   */
  public function formsBySection(): array;

}
