<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * User display hooks for BCCOP Certifications.
 */
class UserHooks {

  /**
   * Media reference field on bccop_certification.
   */
  const FILES_FIELD = 'field_bccop_certification_files';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for user.html.twig.
   *
   * Gives full user pages a certificate_files variable: the files on the
   * user's BCCOP Certifications (newest year first, then in field order), as
   * url and name (the raw filename), limited to certifications the viewer may
   * see.
   */
  #[Hook('preprocess_user')]
  public function preprocessUser(array &$variables): void {
    if (($variables['elements']['#view_mode'] ?? '') !== 'full') {
      return;
    }

    // Rebuilt when any certification changes; differs per viewer (access).
    $cacheability = (new CacheableMetadata())
      ->addCacheTags(['bccop_certification_list'])
      ->addCacheContexts(['user']);

    $storage = $this->entityTypeManager->getStorage('bccop_certification');
    $file_storage = $this->entityTypeManager->getStorage('file');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('uid', $variables['user']->id())
      ->sort('certification_year', 'DESC')
      ->execute();

    $files = [];
    foreach ($storage->loadMultiple($ids) as $certification) {
      $access = $certification->access('view', NULL, TRUE);
      $cacheability->addCacheableDependency($access)->addCacheableDependency($certification);
      if (!$access->isAllowed() || !$certification->hasField(self::FILES_FIELD)) {
        continue;
      }
      // referencedEntities() keeps the field's order.
      foreach ($certification->get(self::FILES_FIELD)->referencedEntities() as $media) {
        $cacheability->addCacheableDependency($media);
        // The media type's source field holds the file ID, whatever the
        // field is called.
        $fid = $media->getSource()->getSourceFieldValue($media);
        $file = $fid ? $file_storage->load($fid) : NULL;
        if (!$file) {
          continue;
        }
        $cacheability->addCacheableDependency($file);
        $files[] = [
          'url' => $this->fileUrlGenerator->generateString($file->getFileUri()),
          'name' => $file->getFilename(),
        ];
      }
    }

    $variables['certificate_files'] = $files;
    // Merge, so cache data added by other preprocess hooks is kept.
    CacheableMetadata::createFromRenderArray($variables)->merge($cacheability)->applyTo($variables);
  }

}
