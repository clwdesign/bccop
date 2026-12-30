<?php

namespace Drupal\bccop_certifications;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\user\EntityOwnerInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\webform\WebformSubmissionInterface;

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
   * Each form's status comes from this certification's submission for it:
   * open (none; url is the blank form), draft or submitted (url is the
   * submission's edit page).
   *
   * @return array
   *   field_bccop_form_section key => list of url, title and status (a
   *   status_types key), sorted by title.
   */
  public function formsBySection(): array;

  /**
   * Loads the certification for an owner and year, or NULL.
   */
  public static function loadForOwnerYear(int $uid, int $year): ?static;

  /**
   * Loads an owner's certification for the "Active certification year"
   * setting, or NULL.
   */
  public static function loadActiveForOwner(int $uid): ?static;

  /**
   * Returns this certification's submission for a webform, or NULL.
   */
  public function submissionFor(string $webform_id): ?WebformSubmissionInterface;

  /**
   * Returns the front-end edit URL of this certification's submission for a
   * webform node, or NULL when there is none.
   *
   * The submission's own toUrl() gives the admin path instead.
   */
  public function submissionUrl(NodeInterface $node): ?Url;

}
