<?php

namespace Drupal\bccop_civicrm\Organization;

use Drupal\civicrm\Civicrm;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Member organization helpers: lookups, the profile button and template data.
 */
class OrganizationService {

  use StringTranslationTrait;

  public function __construct(
    protected AccountProxyInterface $currentUser,
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the CiviCRM organization (employer) ID of a Drupal user, or NULL.
   */
  public function userOrganizationId(int $uid): ?int {
    $this->civicrm->initialize();
    $contact = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('employer_id')
      ->addJoin('UFMatch AS uf', 'INNER', ['uf.contact_id', '=', 'id'])
      ->addWhere('uf.uf_id', '=', $uid)
      ->addWhere('employer_id', 'IS NOT NULL')
      ->addWhere('employer_id.is_deleted', '=', FALSE)
      ->execute()
      ->first();
    return $contact ? (int) $contact['employer_id'] : NULL;
  }

  /**
   * Returns the "Edit organization" button's url, text and icon, or NULL.
   *
   * Only for your own user ID, because the form always edits the logged-in
   * user's organization.
   *
   * @param int $uid
   *   The user whose page is shown.
   *
   * @return array{url: string, text: string|\Drupal\Core\StringTranslation\TranslatableMarkup, icon: string}|null
   *   The theme builds the button from these.
   */
  public function buildLink(int $uid): ?array {
    if ($uid !== (int) $this->currentUser->id()
      || !$this->currentUser->hasPermission('edit my contact')
      || !$this->userOrganizationId($uid)) {
      return NULL;
    }

    // Set at /admin/config/bccop-civicrm.
    $settings = $this->configFactory->get('bccop_civicrm.settings');
    $text = trim((string) $settings->get('dashboard.organization_button_text'));

    return [
      'url' => Url::fromUserInput('/civicrm/organization')->toString(),
      'text' => $text !== '' ? $text : $this->t('Edit your profile'),
      'icon' => trim((string) $settings->get('icons.organization_icon')),
    ];
  }

  /**
   * Returns an organization's CiviCRM details for templates, or NULL.
   *
   * Custom fields are found automatically, so new ones appear without code
   * changes. Choice fields give their labels, not stored values.
   *
   * @return array|null
   *   id, name, email, phone, websites, address (street, supplemental, city,
   *   province, postalCode, country), fields (single-value custom fields by
   *   CiviCRM name), inspectionSites (primary first) and contacts
   *   (employees). NULL if there's no such organization.
   */
  public function buildData(int $organization_id): ?array {
    if ($organization_id < 1) {
      return NULL;
    }
    $this->civicrm->initialize();

    // Custom fields on organizations, split into single-value groups and
    // multi-record groups (such as inspection sites).
    $single = [];
    $multiple = [];
    $custom_fields = \Civi\Api4\CustomField::get(FALSE)
      ->addSelect('name', 'data_type', 'option_group_id', 'custom_group_id.name', 'custom_group_id.is_multiple')
      ->addWhere('custom_group_id.extends', '=', 'Organization')
      ->addWhere('custom_group_id.is_active', '=', TRUE)
      ->addWhere('is_active', '=', TRUE)
      ->execute();
    foreach ($custom_fields as $field) {
      $has_label = $field['option_group_id'] || in_array($field['data_type'], ['StateProvince', 'Country'], TRUE);
      $select = $field['name'] . ($has_label ? ':label' : '');
      if ($field['custom_group_id.is_multiple']) {
        $multiple[$field['custom_group_id.name']][$field['name']] = $select;
      }
      else {
        $single[$field['name']] = $field['custom_group_id.name'] . '.' . $select;
      }
    }

    $contact = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('id', 'organization_name', 'email_primary.email', 'phone_primary.phone')
      ->addSelect('address_primary.street_address', 'address_primary.supplemental_address_1', 'address_primary.city')
      ->addSelect('address_primary.state_province_id:label', 'address_primary.postal_code', 'address_primary.country_id:label')
      ->addSelect(...array_values($single))
      ->addWhere('id', '=', $organization_id)
      ->addWhere('contact_type', '=', 'Organization')
      ->addWhere('is_deleted', '=', FALSE)
      ->execute()
      ->first();
    if (!$contact) {
      return NULL;
    }

    $organization = [
      'id' => $contact['id'],
      'name' => $contact['organization_name'],
      'email' => $contact['email_primary.email'],
      'phone' => $contact['phone_primary.phone'],
      'websites' => \Civi\Api4\Website::get(FALSE)
        ->addSelect('url')
        ->addWhere('contact_id', '=', $organization_id)
        ->execute()
        ->column('url'),
      'address' => [
        'street' => $contact['address_primary.street_address'],
        'supplemental' => $contact['address_primary.supplemental_address_1'],
        'city' => $contact['address_primary.city'],
        'province' => $contact['address_primary.state_province_id:label'],
        'postalCode' => $contact['address_primary.postal_code'],
        'country' => $contact['address_primary.country_id:label'],
      ],
      'fields' => [],
      'inspectionSites' => [],
      'contacts' => [],
    ];
    foreach ($single as $name => $select) {
      $organization['fields'][$name] = $contact[$select] ?? NULL;
    }

    if (isset($multiple['BCCOP_Inspection_Sites'])) {
      $site_fields = $multiple['BCCOP_Inspection_Sites'];
      $sites = \Civi\Api4\CustomValue::get('BCCOP_Inspection_Sites', FALSE)
        ->addSelect(...array_values($site_fields))
        ->addWhere('entity_id', '=', $organization_id)
        ->addOrderBy('is_primary', 'DESC')
        ->addOrderBy('id')
        ->execute();
      foreach ($sites as $site) {
        $organization['inspectionSites'][] = array_map(fn($select) => $site[$select] ?? NULL, $site_fields);
      }
    }

    $employees = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('display_name', 'first_name', 'last_name', 'job_title', 'email_primary.email', 'phone_primary.phone')
      ->addWhere('employer_id', '=', $organization_id)
      ->addWhere('is_deleted', '=', FALSE)
      ->addOrderBy('sort_name')
      ->execute();
    foreach ($employees as $employee) {
      $organization['contacts'][] = [
        'name' => $employee['display_name'],
        'firstName' => $employee['first_name'],
        'lastName' => $employee['last_name'],
        'jobTitle' => $employee['job_title'],
        'email' => $employee['email_primary.email'],
        'phone' => $employee['phone_primary.phone'],
      ];
    }

    return $organization;
  }

}
