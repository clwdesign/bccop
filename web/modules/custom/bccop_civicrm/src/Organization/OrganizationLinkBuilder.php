<?php

namespace Drupal\bccop_civicrm\Organization;

use Drupal\civicrm\Civicrm;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Provides the "Edit organization" button data for a member's own profile.
 */
class OrganizationLinkBuilder {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the button's url, text and icon, or NULL if there's no button.
   *
   * @param int $uid
   *   The user whose profile is shown. Only your own profile gets the button,
   *   because the form always edits the logged-in user's organization.
   *
   * @return array{url: string, text: string|\Drupal\Core\StringTranslation\TranslatableMarkup, icon: string}|null
   *   The theme builds the button from these.
   */
  public function build(int $uid): ?array {
    if ($uid !== (int) $this->currentUser->id() || !$this->currentUser->hasPermission('edit my contact')) {
      return NULL;
    }

    $this->civicrm->initialize();
    $contact = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('id')
      ->addJoin('UFMatch AS uf', 'INNER', ['uf.contact_id', '=', 'id'])
      ->addWhere('uf.uf_id', '=', $uid)
      ->addWhere('employer_id', 'IS NOT NULL')
      ->addWhere('employer_id.is_deleted', '=', FALSE)
      ->execute()
      ->first();
    if (!$contact) {
      return NULL;
    }

    // Set at /admin/config/bccop-civicrm.
    $settings = $this->configFactory->get('bccop_civicrm.settings');
    $text = trim((string) $settings->get('dashboard.edit_organization_button_text'));

    return [
      'url' => Url::fromUserInput('/civicrm/organization')->toString(),
      'text' => $text !== '' ? $text : $this->t('Edit your profile'),
      'icon' => trim((string) $settings->get('icons.organization_icon')),
    ];
  }

}
