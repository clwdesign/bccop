<?php

namespace Drupal\bccop_civicrm\Organization;

use Drupal\civicrm\Civicrm;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the "Edit organization" link on a member's own profile.
 */
class OrganizationLinkBuilder implements TrustedCallbackInterface {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['build'];
  }

  /**
   * Lazy builder: links to /civicrm/organization if you have an organization.
   *
   * @param int $uid
   *   The user whose profile is shown. Only your own profile gets the link,
   *   because the form always edits the logged-in user's organization.
   */
  public function build(int $uid): array {
    // CiviCRM changes don't clear Drupal caches, so never cache this.
    $build = ['#cache' => ['max-age' => 0]];

    if ($uid !== (int) $this->currentUser->id() || !$this->currentUser->hasPermission('edit my contact')) {
      return $build;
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
      return $build;
    }

    // Set at /admin/config/bccop-civicrm (Dashboard group).
    $text = trim((string) $this->configFactory->get('bccop_civicrm.settings')->get('dashboard.edit_organization_button_text'));

    $build['link'] = [
      '#type' => 'link',
      '#title' => $text !== '' ? $text : $this->t('Edit your profile'),
      '#url' => Url::fromUserInput('/civicrm/organization'),
      '#attributes' => [
        'class' => [
          'inline-flex', 'items-center', 'text-white', 'bg-brand',
          'hover:bg-brand-strong', 'focus:ring-4', 'focus:ring-brand-medium',
          'focus:outline-none', 'shadow-xs', 'font-medium', 'leading-5',
          'rounded-base', 'text-sm', 'px-4', 'py-2.5',
        ],
      ],
    ];
    return $build;
  }

}
