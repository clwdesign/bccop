<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\media\MediaInterface;

/**
 * Media access hooks for BCCOP Certifications.
 */
class MediaHooks {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_access() for media.
   *
   * BCCOP Certification File media (and so their private files) can only be
   * viewed by someone who can view a certification they're attached to, or
   * by media admins. Forbidden otherwise, which overrides the "view media"
   * permission.
   */
  #[Hook('media_access')]
  public function mediaAccess(MediaInterface $media, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation !== 'view' || $media->bundle() !== 'bccop_certification_file') {
      return AccessResult::neutral();
    }

    // Forbidden below would also block media admins, so let them through.
    if ($account->hasPermission('administer media')) {
      return AccessResult::neutral()->cachePerPermissions();
    }

    $result = AccessResult::forbidden('Only visible to people who can view its BCCOP Certification.')
      ->addCacheTags(['bccop_certification_list'])
      ->cachePerUser();

    $storage = $this->entityTypeManager->getStorage('bccop_certification');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition(UserHooks::FILES_FIELD, $media->id())
      ->execute();
    foreach ($storage->loadMultiple($ids) as $certification) {
      $access = $certification->access('view', $account, TRUE);
      if ($access->isAllowed()) {
        // Neutral: the normal "view media" permission then decides.
        return AccessResult::neutral()->addCacheableDependency($access)->addCacheTags(['bccop_certification_list'])->cachePerUser();
      }
    }
    return $result;
  }

}
