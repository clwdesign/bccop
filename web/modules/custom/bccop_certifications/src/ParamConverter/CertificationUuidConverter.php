<?php

namespace Drupal\bccop_certifications\ParamConverter;

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\ParamConverter\EntityConverter;
use Symfony\Component\Routing\Route;

/**
 * Loads BCCOP Certifications in URLs by UUID.
 */
class CertificationUuidConverter extends EntityConverter {

  /**
   * {@inheritdoc}
   */
  public function convert($value, $definition, $name, array $defaults) {
    if (!Uuid::isValid((string) $value)) {
      return NULL;
    }
    $certification = $this->entityRepository->loadEntityByUuid('bccop_certification', $value);
    // The parent picks the right translation.
    return $certification ? parent::convert($certification->id(), $definition, $name, $defaults) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route) {
    return ($definition['type'] ?? '') === 'entity:bccop_certification';
  }

}
