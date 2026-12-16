<?php

declare(strict_types=1);

namespace Drupal\bccop_civicrm\Organization;

use Civi\Api4\Organization;

/**
 * Keeps BCCOP Member ID unique across organizations.
 *
 * Organizations in the trash keep their ID, so restoring one can't create a
 * duplicate. Upper and lower case count as the same.
 *
 * Don't replace this with a unique database index: CiviCRM saves custom fields
 * with "ON DUPLICATE KEY UPDATE", so a duplicate could overwrite the other
 * organization's details instead of failing.
 */
final class MemberIdValidator {

  public const FIELD = 'Organization_Details.BCCOP_Member_ID';

  /**
   * Shows an error on CiviCRM's contact edit screens.
   *
   * @see hook_civicrm_validateForm()
   */
  public static function validateForm(array $values, object $form, array &$errors): void {
    $field = \CRM_Core_BAO_CustomField::getFieldByName(self::FIELD);
    if (!$field || !method_exists($form, 'getContactID')) {
      return;
    }
    foreach ($values as $key => $value) {
      // Edit screens name the input custom_<field id>_<row id>.
      if (!is_string($value) || !preg_match('/^custom_' . $field['id'] . '_-?\d+$/', (string) $key)) {
        continue;
      }
      $message = self::getError($value, (int) $form->getContactID());
      if ($message) {
        $errors[$key] = $message;
      }
    }
  }

  /**
   * Blocks duplicates from any other source, such as the API and imports.
   *
   * @throws \CRM_Core_Exception
   *
   * @see hook_civicrm_customPre()
   */
  public static function beforeSave(int $entityId, array &$params): void {
    $field = \CRM_Core_BAO_CustomField::getFieldByName(self::FIELD);
    if (!$field) {
      return;
    }
    foreach ($params as &$param) {
      if ((int) ($param['custom_field_id'] ?? 0) !== (int) $field['id'] || !is_string($param['value'] ?? NULL)) {
        continue;
      }
      $param['value'] = trim($param['value']);
      $message = self::getError($param['value'], $entityId);
      if ($message) {
        throw new \CRM_Core_Exception($message, 'duplicate_member_id', ['show_detailed_error' => TRUE]);
      }
    }
  }

  /**
   * Returns an error message if another organization has this Member ID.
   */
  private static function getError(string $value, int $organizationId): ?string {
    $value = trim($value);
    // CiviCRM passes the text "null" when a field is cleared.
    if ($value === '' || $value === 'null') {
      return NULL;
    }
    $other = Organization::get(FALSE)
      ->addSelect('display_name', 'is_deleted')
      ->addWhere(self::FIELD, '=', $value)
      ->addWhere('id', '!=', $organizationId)
      ->addWhere('is_deleted', 'IN', [TRUE, FALSE])
      ->setLimit(1)
      ->execute()
      ->first();
    if (!$other) {
      return NULL;
    }
    return sprintf(
      'BCCOP Member ID "%s" is already used by %s%s.',
      $value,
      $other['display_name'],
      $other['is_deleted'] ? ' (in the trash)' : ''
    );
  }

}
