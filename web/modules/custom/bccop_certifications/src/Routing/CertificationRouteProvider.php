<?php

namespace Drupal\bccop_certifications\Routing;

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;

/**
 * Builds BCCOP Certification routes that use the UUID instead of the ID.
 */
class CertificationRouteProvider extends AdminHtmlRouteProvider {

  /**
   * {@inheritdoc}
   */
  public function getRoutes(EntityTypeInterface $entity_type) {
    $routes = parent::getRoutes($entity_type);
    foreach ($routes as $route) {
      // Core only allows digits here.
      if ($route->hasRequirement('bccop_certification')) {
        $route->setRequirement('bccop_certification', Uuid::VALID_PATTERN);
      }
    }
    return $routes;
  }

}
