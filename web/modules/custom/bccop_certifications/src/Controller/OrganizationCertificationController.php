<?php

namespace Drupal\bccop_certifications\Controller;

use Drupal\civicrm\Civicrm;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Creates a BCCOP Certification from a CiviCRM organization.
 */
class OrganizationCertificationController extends ControllerBase {

  public function __construct(
    #[Autowire(service: 'civicrm')]
    protected Civicrm $civicrm,
  ) {}

  /**
   * Creates the active year's certification, owned by the organization's login.
   *
   * Always returns to the organization's CiviCRM page with a message.
   */
  public function createForOrganization(int $contact_id): RedirectResponse {
    $this->civicrm->initialize();
    $back = new RedirectResponse(Url::fromUserInput('/civicrm/contact/view', [
      'query' => ['reset' => 1, 'cid' => $contact_id],
    ])->toString());

    $organization = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('display_name')
      ->addWhere('id', '=', $contact_id)
      ->addWhere('contact_type', '=', 'Organization')
      ->addWhere('is_deleted', '=', FALSE)
      ->execute()
      ->first();
    if (!$organization) {
      $this->messenger()->addError($this->t('Contact @id is not an organization.', ['@id' => $contact_id]));
      return $back;
    }

    // The primary contact: the organization's employee with a website login.
    $logins = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('display_name', 'uf.uf_id')
      ->addJoin('UFMatch AS uf', 'INNER', ['uf.contact_id', '=', 'id'])
      ->addWhere('employer_id', '=', $contact_id)
      ->addWhere('is_deleted', '=', FALSE)
      ->execute();
    if ($logins->count() !== 1) {
      $this->messenger()->addError($logins->count()
        ? $this->t('%org has @count contacts with a website login (%names). A certification needs exactly one owner.', [
          '%org' => $organization['display_name'],
          '@count' => $logins->count(),
          '%names' => implode(', ', $logins->column('display_name')),
        ])
        : $this->t('%org has no contact with a website login, so there is no user to own the certification.', [
          '%org' => $organization['display_name'],
        ]));
      return $back;
    }

    // certification_year is filled in by CertificationHooks::create().
    $certification = $this->entityTypeManager()->getStorage('bccop_certification')->create([
      'uid' => (int) $logins->first()['uf.uf_id'],
      'organization_id' => $contact_id,
      'status' => TRUE,
      'forms_access' => FALSE,
      'member_verified' => FALSE,
      'manual_submission' => FALSE,
      'package_sent' => FALSE,
      'admin_processed' => FALSE,
    ]);

    // Includes the one-certification-per-user-per-year rule.
    $violations = $certification->validate();
    if ($violations->count()) {
      foreach ($violations as $violation) {
        $this->messenger()->addError($violation->getMessage());
      }
      return $back;
    }

    try {
      $certification->save();
    }
    catch (EntityStorageException $e) {
      // preSave() repeats the duplicate check in case one was created meanwhile.
      $this->messenger()->addError($e->getMessage());
      return $back;
    }

    $this->messenger()->addStatus($this->t('Created BCCOP Certification %name. <a href=":edit">Edit the certification</a>.', [
      '%name' => $certification->label(),
      ':edit' => $certification->toUrl('edit-form')->toString(),
    ]));
    return $back;
  }

}
