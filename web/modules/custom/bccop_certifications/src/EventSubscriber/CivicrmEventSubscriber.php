<?php

namespace Drupal\bccop_certifications\EventSubscriber;

use Civi\Core\Event\GenericHookEvent;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Listens to CiviCRM hooks for BCCOP Certifications.
 */
final class CivicrmEventSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      'hook_civicrm_summaryActions' => 'onSummaryActions',
    ];
  }

  /**
   * Adds "Create BCCOP Certification" to an organization's Actions menu.
   */
  public function onSummaryActions(GenericHookEvent $event): void {
    $contact_id = (int) $event->contactID;
    // The contact search page builds this menu without a contact.
    if (!$contact_id || !$this->currentUser->hasPermission('administer bccop_certification entity')) {
      return;
    }

    $is_organization = \Civi\Api4\Contact::get(FALSE)
      ->selectRowCount()
      ->addWhere('id', '=', $contact_id)
      ->addWhere('contact_type', '=', 'Organization')
      ->execute()
      ->count();
    if (!$is_organization) {
      return;
    }

    $event->actions['otherActions']['bccop_certification'] = [
      'title' => (string) $this->t('Create BCCOP Certification'),
      'description' => (string) $this->t("Create this year's BCCOP Certification"),
      'weight' => 30,
      'ref' => 'bccop-create-certification',
      'key' => 'bccop_certification',
      'href' => Url::fromRoute('bccop_certifications.create_for_organization', ['contact_id' => $contact_id])->toString(),
      'icon' => 'crm-i fa-certificate',
    ];
  }

}
