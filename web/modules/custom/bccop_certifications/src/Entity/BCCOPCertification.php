<?php

namespace Drupal\bccop_certifications\Entity;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EditorialContentEntityBase;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\bccop_certifications\BCCOPCertificationInterface;
use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the BCCOP Certification entity.
 *
 * @ingroup bccop_certification
 */
#[ContentEntityType(
  id: 'bccop_certification',
  label: new TranslatableMarkup('BCCOP Certification'),
  label_collection: new TranslatableMarkup('BCCOP Certifications'),
  label_singular: new TranslatableMarkup('BCCOP Certification'),
  label_plural: new TranslatableMarkup('BCCOP Certifications'),
  label_count: [
    'singular' => '@count BCCOP Certification',
    'plural' => '@count BCCOP Certifications',
  ],
  handlers: [
    'view_builder' => 'Drupal\Core\Entity\EntityViewBuilder',
    'list_builder' => 'Drupal\bccop_certifications\BCCOPCertificationListBuilder',
    'views_data' => 'Drupal\views\EntityViewsData',
    'form' => [
      'default' => 'Drupal\bccop_certifications\Form\BCCOPCertificationForm',
      'add' => 'Drupal\bccop_certifications\Form\BCCOPCertificationForm',
      'edit' => 'Drupal\bccop_certifications\Form\BCCOPCertificationForm',
      'delete' => 'Drupal\Core\Entity\ContentEntityDeleteForm',
    ],
    'access' => 'Drupal\bccop_certifications\BCCOPCertificationAccessControlHandler',
    // Builds the canonical, add, edit, delete and collection routes from
    // 'links' below; add, edit and delete use the admin theme.
    'route_provider' => [
      'html' => 'Drupal\bccop_certifications\Routing\CertificationRouteProvider',
    ],
  ],
  base_table: 'bccop_certification',
  data_table: 'bccop_certification_field_data',
  revision_table: 'bccop_certification_revision',
  revision_data_table: 'bccop_certification_field_revision',
  translatable: TRUE,
  show_revision_ui: TRUE,
  admin_permission: 'administer bccop_certification entity',
  entity_keys: [
    'id' => 'id',
    'revision' => 'revision_id',
    'label' => 'name',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
    'published' => 'status',
    'owner' => 'uid',
  ],
  revision_metadata_keys: [
    'revision_user' => 'revision_user',
    'revision_created' => 'revision_created',
    'revision_log_message' => 'revision_log_message',
  ],
  links: [
    'canonical' => '/certification/{bccop_certification}',
    'add-form' => '/admin/structure/bccop-certifications/add',
    'edit-form' => '/admin/structure/bccop-certifications/{bccop_certification}/edit',
    'delete-form' => '/admin/structure/bccop-certifications/{bccop_certification}/delete',
    'collection' => '/admin/structure/bccop-certifications',
  ],
  field_ui_base_route: 'bccop_certifications.bccop_certification_settings',
  constraints: [
    'BCCOPUniqueOwnerYear' => [],
  ],
)]
class BCCOPCertification extends EditorialContentEntityBase implements BCCOPCertificationInterface {

  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime() {
    return $this->get('created')->value;
  }

  public function getName() {
    return $this->label();
  }

  public function setName(string $name) {
    $this->set('name', $name);
    return $this;
  }

  public static function loadFromOwnerId(string $uid) {
    $result = \Drupal::entityQuery('bccop_certification')
      ->condition('uid', $uid)
      ->accessCheck(TRUE)
      ->execute();

    if (count($result) == 0) {
      return NULL;
    }

    $bccop_certification = self::load($result[array_key_first($result)]);

    return $bccop_certification;
  }

  /**
   * {@inheritdoc}
   *
   * Blocks a second certification for the same owner and year, also for saves
   * that skip validation. The name is set in CertificationHooks::presave().
   */
  public function preSave(EntityStorageInterface $storage) {
    parent::preSave($storage);

    if ($duplicate = $this->findOwnerYearDuplicate()) {
      throw new EntityStorageException(sprintf(
        'User %d already has BCCOP Certification %d for %s.',
        $this->getOwnerId(),
        $duplicate,
        $this->get('certification_year')->value,
      ));
    }
  }

  /**
   * Finds another certification with the same owner and year.
   *
   * @return int|null
   *   The other certification's ID, or NULL if there is none.
   */
  public function findOwnerYearDuplicate(): ?int {
    $uid = (int) $this->getOwnerId();
    $year = $this->get('certification_year')->value;

    // Nothing to compare without a year (the required-field check reports
    // that). Skip uid 0: when a user account is cancelled, Drupal can reassign
    // its content to Anonymous, so several of those may share a year.
    if ($uid === 0 || $year === NULL || $year === '') {
      return NULL;
    }

    $query = $this->entityTypeManager()->getStorage('bccop_certification')->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $uid)
      ->condition('certification_year', $year)
      ->range(0, 1);
    // When editing, don't count this certification itself.
    if (!$this->isNew()) {
      $query->condition('id', $this->id(), '<>');
    }
    $ids = $query->execute();

    return $ids ? (int) reset($ids) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function hasFormsAccess(): bool {
    return (bool) $this->get('forms_access')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function needsMemberVerification(): bool {
    return $this->hasFormsAccess() && !$this->get('member_verified')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isReadyForForms(): bool {
    return $this->hasFormsAccess()
      && $this->get('member_verified')->value
      && !$this->get('manual_submission')->value
      && !$this->get('package_sent')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isUnavailable(int $active_year): bool {
    return !$this->hasFormsAccess()
      || (int) $this->get('certification_year')->value !== $active_year
      || $active_year !== (int) date('Y');
  }

  /**
   * {@inheritdoc}
   */
  public function statusFlags(int $active_year): array {
    $unavailable = $this->isUnavailable($active_year);
    return [
      'formsAccess' => $this->hasFormsAccess(),
      'certificationUnavailable' => $unavailable,
      'profileVerificationNeeded' => $this->needsMemberVerification() && !$unavailable,
      'certificationAccess' => $this->isReadyForForms() && !$unavailable,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function formsBySection(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'webform')
      ->condition('status', 1)
      ->exists('field_bccop_form_section')
      ->sort('title')
      ->execute();
    $sections = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $submission_url = $this->submissionUrl($node);
      $submission = $submission_url ? $this->submissionFor($node->get('webform')->target_id) : NULL;
      [$status, $url] = $submission === NULL
        ? ['open', $node->toUrl()]
        : [$submission->isDraft() ? 'draft' : 'submitted', $submission_url];
      $sections[$node->get('field_bccop_form_section')->value][] = [
        'url' => $url->toString(),
        'title' => $node->label(),
        'status' => $status,
      ];
    }
    return $sections;
  }

  /**
   * {@inheritdoc}
   */
  public static function loadForOwnerYear(int $uid, int $year): ?static {
    $ids = \Drupal::entityTypeManager()->getStorage('bccop_certification')->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $uid)
      ->condition('certification_year', $year)
      ->range(0, 1)
      ->execute();
    return $ids ? static::load(reset($ids)) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public static function loadActiveForOwner(int $uid): ?static {
    $active_year = \Drupal::service(VerificationSync::class)->activeYear();
    return static::loadForOwnerYear($uid, $active_year);
  }

  /**
   * {@inheritdoc}
   */
  public function submissionFor(string $webform_id): ?WebformSubmissionInterface {
    foreach ($this->get('submissions')->referencedEntities() as $submission) {
      if ($submission->bundle() === $webform_id) {
        return $submission;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function submissionUrl(NodeInterface $node): ?Url {
    $submission = $node->hasField('webform') && !$node->get('webform')->isEmpty()
      ? $this->submissionFor($node->get('webform')->target_id)
      : NULL;
    return $submission ? Url::fromRoute('entity.node.webform_submission.edit_form', [
      'node' => $node->id(),
      'webform_submission' => $submission->id(),
    ]) : NULL;
  }

  /**
   * {@inheritdoc}
   *
   * Uses the UUID in URLs instead of the ID.
   */
  protected function urlRouteParameters($rel) {
    $parameters = parent::urlRouteParameters($rel);
    if (isset($parameters['bccop_certification'])) {
      $parameters['bccop_certification'] = $this->uuid();
    }
    return $parameters;
  }

  /**
   * {@inheritdoc}
   *
   * Define the field properties here.
   *
   * Field name, type and size determine the table structure.
   *
   * In addition, we can define how the field and its content can be manipulated
   * in the GUI. The behaviour of the widgets used can be determined here.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {

    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['langcode']->setDisplayOptions('form', ['type' => 'language_select', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));
    $fields['changed']->setTranslatable(TRUE);
    $fields['changed']->setRevisionable(TRUE);

    $fields['uid']
      ->setLabel(t('Authored by'))
      ->setDescription(t('The user ID of the BCCOP operator.'))
      ->setRevisionable(TRUE)
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // ownerBaseFieldDefinitions() makes uid translatable; one owner for all languages.
    $fields['uid']->setTranslatable(FALSE);

    $fields['organization_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('CiviCRM organization ID'))
      ->setDescription(t('The CiviCRM contact ID of the organization this certification belongs to.'))
      ->setRevisionable(TRUE)
      ->setSetting('unsigned', TRUE)
      ->setSetting('min', 1)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_integer',
        'weight' => -5,
        'settings' => ['thousand_separator' => ''],
      ])
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => -5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Certification name'))
      ->setDescription(t('Generated automatically as "{organization name} -- {certification year}", or the owner\'s user ID if there is no organization.'))
      ->setRevisionable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -6,
      ])
      // Not on the form: preSave() sets it.
      ->setDisplayOptions('form', ['region' => 'hidden'])
      ->setDisplayConfigurable('view', TRUE);


    $fields['certification_year'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Certification validity year'))
      ->setDescription(t('The year for which this certification is valid'))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setSetting('min', 2026)
      ->setTranslatable(FALSE)
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'number_integer',
        'weight' => 0,
        'settings' => ['thousand_separator' => ''],
      ])
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 5,
      ]);

    $fields['submissions'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Webform submissions'))
      ->setDescription(t("The webform submissions for this year's certification."))
      ->setSetting('target_type', 'webform_submission')
      ->setRevisionable(TRUE)
      ->setCardinality(\Drupal\Core\Field\FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED)
      ->setDisplayOptions('view', ['label' => 'above', 'type' => 'entity_reference_label', 'weight' => 8])
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 8])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['forms_access'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Forms access'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', t('Yes'))
      ->setSetting('off_label', t('No'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => 11,
        'settings' => [
          'format' => 'default',
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 11,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['member_verified'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Member verified'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', t('Yes'))
      ->setSetting('off_label', t('No'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => 12,
        'settings' => [
          'format' => 'default',
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 12,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['manual_submission'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Manual submission'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', t('Yes'))
      ->setSetting('off_label', t('No'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => 13,
        'settings' => [
          'format' => 'default',
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 13,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['package_sent'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Package sent'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', t('Yes'))
      ->setSetting('off_label', t('No'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => 14,
        'settings' => [
          'format' => 'default',
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 14,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['admin_processed'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Admin processed'))
      ->setRevisionable(TRUE)
      ->setDefaultValue(FALSE)
      ->setSetting('on_label', t('Yes'))
      ->setSetting('off_label', t('No'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => 15,
        'settings' => [
          'format' => 'default',
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 15,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }
}
