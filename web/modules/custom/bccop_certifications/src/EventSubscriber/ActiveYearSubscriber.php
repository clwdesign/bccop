<?php

namespace Drupal\bccop_certifications\EventSubscriber;

use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Re-syncs verification flags when the active certification year changes.
 */
final class ActiveYearSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected VerificationSync $verificationSync,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'onConfigSave'];
  }

  /**
   * Runs a full sync when "Active certification year" is saved with a new value.
   */
  public function onConfigSave(ConfigCrudEvent $event): void {
    if ($event->getConfig()->getName() === 'bccop_certifications.settings' && $event->isChanged('active_year')) {
      $this->verificationSync->syncAll();
    }
  }

}
