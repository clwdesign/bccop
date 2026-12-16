<?php

namespace Drupal\bccop_certifications;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access controller for the bccop_certification entity.
 *
 * @see \Drupal\bccop_certifications\Entity\BCCOPCertification.
 */
class BCCOPCertificationAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   *
   * Link the activities to the permissions. checkAccess is called with the
   * $operation as defined in the routing.yml file.
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    /** @var \Drupal\bccop_certifications\BCCOPCertificationInterface $entity */
    $is_owner = $entity->getOwnerId() == $account->id();

    switch ($operation) {
      case 'view':
        $result = $is_owner
          ? AccessResult::allowedIfHasPermission($account, 'view own bccop_certification entity')
          : AccessResult::allowedIfHasPermission($account, 'view bccop_certification entity');
        break;

      // Drupal's name for editing is 'update' (entity forms, Views, list links).
      case 'update':
        $result = $is_owner
          ? AccessResult::allowedIfHasPermission($account, 'edit own bccop_certification entity')
          : AccessResult::allowedIfHasPermission($account, 'edit bccop_certification entity');
        break;

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'delete bccop_certification entity');

      default:
        // Other operations (revisions, 'view label', ...): only users with the
        // admin permission, handled by the parent.
        return parent::checkAccess($entity, $operation, $account);
    }

    // The result depends on who the user is and who owns this certification.
    return $result->cachePerUser()->addCacheableDependency($entity);
  }

  /**
   * {@inheritdoc}
   *
   * Separate from the checkAccess because the entity does not yet exist, it
   * will be created during the 'add' process.
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'add bccop_certification entity');
  }

  /**
   * Fields only admins may change. Members still see them on the certification.
   */
  protected const ADMIN_ONLY_FIELDS = [
    'uid',
    'organization_id',
    'status',
    'certification_year',
    'submissions',
    'forms_access',
    'member_verified',
    'manual_submission',
    'package_sent',
    'admin_processed',
  ];

  /**
   * {@inheritdoc}
   */
  protected function checkFieldAccess($operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL) {
    if ($operation === 'edit' && in_array($field_definition->getName(), static::ADMIN_ONLY_FIELDS, TRUE)) {
      // The admin permission isn't applied to fields automatically, so list it.
      return AccessResult::allowedIfHasPermissions($account, [
        'edit bccop_certification entity',
        'administer bccop_certification entity',
      ], 'OR');
    }

    return parent::checkFieldAccess($operation, $field_definition, $account, $items);
  }

}
