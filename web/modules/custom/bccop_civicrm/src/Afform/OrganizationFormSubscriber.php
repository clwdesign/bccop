<?php

declare(strict_types=1);

namespace Drupal\bccop_civicrm\Afform;

use Civi\Afform\Event\AfformSubmitEvent;

/**
 * Controls Member Status on organizations saved through the "Organization" form.
 *
 * New organizations are always set to Pending. Member Status submitted from
 * the browser is discarded, so members can never change it themselves.
 */
final class OrganizationFormSubscriber {

  public const FORM_NAME = 'afformOrganization';
  public const ENTITY_NAME = 'Organization1';
  public const STATUS_FIELD = 'Organization_Details.Member_Status';
  public const STATUS_PENDING = 'Pending';

  /**
   * Listener for civi.afform.submit.
   */
  public static function onSubmit(AfformSubmitEvent $event): void {
    if (($event->getAfform()['name'] ?? NULL) !== self::FORM_NAME
      || $event->getEntityName() !== self::ENTITY_NAME) {
      return;
    }
    $records = $event->getRecords();
    foreach ($records as &$record) {
      unset($record['fields'][self::STATUS_FIELD]);
      if (empty($record['fields']['id'])) {
        $record['fields'][self::STATUS_FIELD] = self::STATUS_PENDING;
      }
    }
    unset($record);
    $event->setRecords($records);
  }

}
