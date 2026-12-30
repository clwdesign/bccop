<?php

namespace Drupal\bccop_civicrm\Hook;

use Drupal\bccop_civicrm\Organization\OrganizationService;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Site-wide warnings for admins. Add new checks to pageTop().
 */
class WarningHooks {

  public function __construct(
    protected OrganizationService $organizationService,
    protected MessengerInterface $messenger,
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_page_top().
   *
   * Runs on full page loads only (not AJAX), so each warning shows once per
   * page.
   */
  #[Hook('page_top')]
  public function pageTop(array &$page_top): void {
    if (!$this->currentUser->hasPermission('administer site configuration')) {
      return;
    }
    $warnings = [
      ...$this->organizationService->industrySyncProblems(),
    ];
    foreach ($warnings as $warning) {
      $this->messenger->addWarning($warning);
    }
  }

}
