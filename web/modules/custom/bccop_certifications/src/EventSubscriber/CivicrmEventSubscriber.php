<?php

namespace Drupal\bccop_certifications\EventSubscriber;

use Civi\Afform\Event\AfformSubmitEvent;
use Civi\Core\Event\GenericHookEvent;
use Drupal\bccop_certifications\Verification\VerificationSync;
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
    protected VerificationSync $verificationSync,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      'hook_civicrm_summaryActions' => 'onSummaryActions',
      // CiviCRM saves the form's records at priority 0.
      'civi.afform.submit' => [
        ['onOrganizationFormSubmitBefore', 5],
        ['onOrganizationFormSubmitAfter', -10],
      ],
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

  /**
   * Organization form, before saving: keeps "Changes verified by" only if needed.
   *
   * Checked against the certification itself, not the copied flag, so a
   * hand-crafted submission can't set it.
   */
  public function onOrganizationFormSubmitBefore(AfformSubmitEvent $event): void {
    if (!$this->isOrganizationForm($event)) {
      return;
    }
    $records = $event->getRecords();
    foreach ($records as &$record) {
      if (!$this->verificationSync->isVerificationNeeded((int) ($record['fields']['id'] ?? 0))) {
        unset($record['fields'][VerificationSync::VERIFIED_BY_FIELD]);
      }
    }
    unset($record);
    $event->setRecords($records);
  }

  /**
   * Organization form, after saving: a filled-in "Changes verified by" marks
   * the active-year certification as member-verified.
   */
  public function onOrganizationFormSubmitAfter(AfformSubmitEvent $event): void {
    if (!$this->isOrganizationForm($event)) {
      return;
    }
    foreach ($event->getRecords() as $index => $record) {
      $organization_id = (int) $event->getEntityId($index);
      $verified_by = trim((string) ($record['fields'][VerificationSync::VERIFIED_BY_FIELD] ?? ''));
      // No ID means CiviCRM didn't save the organization; leave it unverified.
      if ($organization_id && $verified_by !== '') {
        $this->verificationSync->markVerified($organization_id);
      }
    }
  }

  /**
   * Whether the event is the Organization entity of the "Organization" form.
   */
  private function isOrganizationForm(AfformSubmitEvent $event): bool {
    return ($event->getAfform()['name'] ?? NULL) === 'afformOrganization'
      && $event->getEntityName() === 'Organization1';
  }

}
