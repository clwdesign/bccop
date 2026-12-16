<?php

declare(strict_types=1);

namespace Drupal\bccop_civicrm\EventSubscriber;

use Civi\Afform\Event\AfformSubmitEvent;
use Civi\Core\Event\GenericHookEvent;
use Drupal\bccop_civicrm\Afform\OrganizationFormSubscriber;
use Drupal\bccop_civicrm\Organization\MemberIdValidator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Listens to CiviCRM events and hooks.
 *
 * CiviCRM has its own event dispatcher and calls Drupal hooks only as
 * procedural functions. The civicrm module attaches services tagged
 * "civicrm.event_subscriber" to that dispatcher when CiviCRM boots, so this
 * module needs no .module file.
 *
 * @see \Drupal\civicrm\EventSubscriberRegistrar
 */
final class CivicrmEventSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // Priority 5: after afform's preprocessContact (10), before the save (0).
      'civi.afform.submit' => ['onAfformSubmit', 5],
      'hook_civicrm_validateForm' => 'onValidateForm',
      'hook_civicrm_customPre' => 'onCustomPre',
    ];
  }

  /**
   * Sets Member Status on organizations saved through the Organization form.
   */
  public function onAfformSubmit(AfformSubmitEvent $event): void {
    OrganizationFormSubscriber::onSubmit($event);
  }

  /**
   * Shows duplicate Member ID errors on CiviCRM's contact edit screens.
   *
   * @see hook_civicrm_validateForm()
   */
  public function onValidateForm(GenericHookEvent $event): void {
    MemberIdValidator::validateForm($event->fields, $event->form, $event->errors);
  }

  /**
   * Blocks duplicate Member IDs from any other source, such as the API.
   *
   * @see hook_civicrm_customPre()
   */
  public function onCustomPre(GenericHookEvent $event): void {
    MemberIdValidator::beforeSave((int) $event->entityID, $event->params);
  }

}
