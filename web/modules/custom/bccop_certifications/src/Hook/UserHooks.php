<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;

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
    protected VerificationSync $verificationSync,
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for user.html.twig.
   *
   * Gives full user pages a certificateFiles variable: the files on the
   * user's BCCOP Certifications (newest year first, then in field order), as
   * url and name (the raw filename), limited to certifications the viewer may
   * see.
   *
   * Also sets profileVerificationNeeded: TRUE on your own profile when your
   * active-year certification has forms_access on and member_verified off.
   *
   * certificationUnavailable is TRUE on your own profile when that
   * certification doesn't exist or has forms_access off, or when the active
   * year isn't the current year. It takes priority over verification.
   *
   * certificationAccess is TRUE on your own profile when that certification
   * is available, member-verified and not yet submitted (manual_submission
   * and package_sent both off).
   *
   * activeCertification is your own certification for the active year, or NULL.
   */
  #[Hook('preprocess_user')]
  public function preprocessUser(array &$variables): void {
    if (($variables['elements']['#view_mode'] ?? '') !== 'full') {
      return;
    }

    // Rebuilt when any certification changes; differs per viewer (access).
    $cacheability = (new CacheableMetadata())
      ->addCacheTags(['bccop_certification_list', 'config:bccop_certifications.settings'])
      ->addCacheContexts(['user']);

    $storage = $this->entityTypeManager->getStorage('bccop_certification');
    $file_storage = $this->entityTypeManager->getStorage('file');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('uid', $variables['user']->id())
      ->sort('certification_year', 'DESC')
      ->execute();

    $is_own_profile = (int) $variables['user']->id() === (int) $this->currentUser->id();
    $active_year = $this->verificationSync->activeYear();
    $forms_access = FALSE;
    $verification_needed = FALSE;
    $ready_for_forms = FALSE;
    $active_certification = NULL;
    $files = [];
    foreach ($storage->loadMultiple($ids) as $certification) {
      if ($is_own_profile
        && (int) $certification->get('certification_year')->value === $active_year) {
        $active_certification = $certification;
      }
      if ($certification === $active_certification && $certification->get('forms_access')->value) {
        $forms_access = TRUE;
        $verification_needed = !$certification->get('member_verified')->value;
        $ready_for_forms = !$verification_needed
          && !$certification->get('manual_submission')->value
          && !$certification->get('package_sent')->value;
      }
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

    $unavailable = $is_own_profile && (!$forms_access || $active_year !== (int) date('Y'));
    // The current year matters here, so don't cache past New Year.
    $cacheability->mergeCacheMaxAge(strtotime('first day of january next year midnight') - time());

    $variables['activeCertification'] = $active_certification;
    $variables['certificateFiles'] = $files;
    $variables['formsAccess'] = $forms_access;
    $variables['certificationUnavailable'] = $unavailable;
    $variables['profileVerificationNeeded'] = $verification_needed && !$unavailable;
    $variables['certificationAccess'] = $ready_for_forms && !$unavailable;
    // Merge, so cache data added by other preprocess hooks is kept.
    CacheableMetadata::createFromRenderArray($variables)->merge($cacheability)->applyTo($variables);
  }

}
