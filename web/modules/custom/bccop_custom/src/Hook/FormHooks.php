<?php

namespace Drupal\bccop_custom\Hook;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Form alter hooks for the BCCOP site.
 */
class FormHooks {

  use StringTranslationTrait;

  public function __construct(
    protected RequestStack $requestStack,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter() for user_login_form.
   */
  #[Hook('form_user_login_form_alter')]
  public function userLoginFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['name']['#title'] = $this->t('BCCOP MEMBER #');

    // Links from an Access Denied page may carry a 'goto' path to return to
    // after login. Only paths on this site are accepted.
    $goto = (string) $this->requestStack->getCurrentRequest()?->query->get('goto', '');
    if ($goto !== '' && str_starts_with($goto, '/') && !UrlHelper::isExternal($goto)) {
      $form_state->set('bccop_custom_goto', $goto);
      $form['#submit'][] = [static::class, 'loginRedirectSubmit'];
    }
  }

  /**
   * Form submit callback: redirects to the 'goto' path after login.
   */
  public static function loginRedirectSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl(Url::fromUserInput($form_state->get('bccop_custom_goto')));
  }

}
