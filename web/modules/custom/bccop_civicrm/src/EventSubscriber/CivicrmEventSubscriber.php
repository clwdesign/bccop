<?php

declare(strict_types=1);

namespace Drupal\bccop_civicrm\EventSubscriber;

use Civi\Afform\Event\AfformSubmitEvent;
use Civi\API\Event\RespondEvent;
use Civi\Api4\Action\Afform\Submit;
use Civi\Core\Event\GenericHookEvent;
use Drupal\bccop_civicrm\Afform\OrganizationFormSubscriber;
use Drupal\bccop_civicrm\Organization\MemberIdValidator;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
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

  public function __construct(
    protected MessengerInterface $messenger,
    protected ConfigFactoryInterface $configFactory,
    protected RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // Priority 5: after afform's preprocessContact (10), before the save (0).
      'civi.afform.submit' => ['onAfformSubmit', 5],
      'civi.api.respond' => 'onApiRespond',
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
   * Sends members back to their profile after saving the Organization form.
   *
   * Runs once the whole form has saved. The profile page then shows the
   * "dashboard.profile_updated_message" setting as a Drupal message, or the
   * form's own confirmation message (set in FormBuilder) if that is empty.
   */
  public function onApiRespond(RespondEvent $event): void {
    $request = $event->getApiRequest();
    if (!$request instanceof Submit || $request->getName() !== OrganizationFormSubscriber::FORM_NAME) {
      return;
    }
    $result = $event->getResponse();
    $response = $result[0] ?? [];
    $setting = $this->configFactory->get('bccop_civicrm.settings')->get('dashboard.profile_updated_message');
    if (!empty($setting['value'])) {
      $build = [
        '#type' => 'processed_text',
        '#text' => $setting['value'],
        '#format' => $setting['format'] ?? 'full_html',
      ];
      $this->messenger->addStatus($this->renderer->renderInIsolation($build));
    }
    elseif (!empty($response['message'])) {
      $this->messenger->addStatus(Markup::create(Xss::filterAdmin($response['message'])));
    }
    unset($response['message']);
    $response['redirect'] = Url::fromRoute('user.page')->toString();
    $result[0] = $response;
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
