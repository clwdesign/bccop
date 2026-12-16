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

}
