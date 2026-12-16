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

}
