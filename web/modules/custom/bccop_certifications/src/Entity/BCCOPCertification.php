<?php

namespace Drupal\bccop_certifications\Entity;

use Drupal\Component\Utility\DiffArray;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\file\Entity\File;
use Drupal\node\Entity\Node;
use Drupal\bccop_certifications\BCCOPCertificationInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\User;
use Drupal\user\EntityOwnerTrait;
use Drupal\user\UserInterface;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;

/**
 * Defines the BCCOPCertification entity.
 *
 * @ingroup bccop_certification
 *
 * @ContentEntityType(
 *   id = "bccop_certification",
 *   label = @Translation("bccop_certification"),
 *   base_table = "bccop_certification",
 *   revision_table = "bccop_certification_revision",
 *   revision_data_table = "bccop_certification_field_revision",
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\bccop_certifications\BCCOPCertificationListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "form" = {
 *       "default" = "Drupal\bccop_certifications\Form\BCCOPCertificationForm",
 *       "add" = "Drupal\bccop_certifications\Form\BCCOPCertificationForm",
 *       "edit" = "Drupal\bccop_certifications\Form\BCCOPCertificationForm",
 *       "delete" = "Drupal\bccop_certifications\Form\BCCOPCertificationDeleteForm"
 *     },
 *     "access" = "Drupal\bccop_certifications\BCCOPCertificationAccessControlHandler",
 *   },
 *   admin_permission = "administer bccop_certification entity",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "name",
 *     "uuid" = "uuid",
 *     "published" = "status",
 *     "revision" = "revision_id",
 *     "owner" = "uid",
 *     "certification_year" = "certification_year",
 *     "submissions" = "submissions"
 *   },
 *   fieldable = TRUE,
 *   revisionable = TRUE,
 *   links = {
 *     "canonical" = "/bccop-certification/{bccop-certification}",
 *     "edit-form" = "/bccop-certification/{bccop-certification}/edit",
 *     "delete-form" = "/admin/bccop-certification/{bccop-certification}/delete",
 *     "collection" = "/admin/bccop-certification/list"
 *   },
 *   field_ui_base_route = "bccop_certifications.bccop_certification_settings",
 *   revision_metadata_keys = {
 *     "revision_user" = "revision_user",
 *     "revision_created" = "revision_created",
 *     "revision_log_message" = "revision_log_message",
 *   },
 * ) */

class BCCOPCertification extends ContentEntityBase implements BCCOPCertificationInterface, EntityPublishedInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;
  use EntityPublishedTrait;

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

	/**
   * {@inheritdoc}
   */
  public function getOwner() {
    return $this->get('uid')->entity;
  }

  /**
   * {@inheritdoc}
   */
  public function getOwnerId() {
    return $this->get('uid')->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwnerId($uid) {
    $this->set('uid', $uid);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwner(UserInterface $account) {
    $this->set('uid', $account->id());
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
   * Define the field properties here.
   *
   * Field name, type and size determine the table structure.
   *
   * In addition, we can define how the field and its content can be manipulated
   * in the GUI. The behaviour of the widgets used can be determined here.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {

    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::publishedBaseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('ID'))
      ->setDescription(t('The ID of the BCCOP Certification entity.'))
      ->setReadOnly(TRUE);

    $fields['uuid'] = BaseFieldDefinition::create('uuid')
      ->setLabel(t('UUID'))
      ->setDescription(t('The UUID of the BCCOP Certification entity.'))
      ->setReadOnly(TRUE);
    
    $fields['langcode'] = BaseFieldDefinition::create('language')
      ->setLabel(t('Language code'))
      ->setDescription(t('The language code of BCCOP Certification entity.'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));
    $fields['changed']->setRevisionable(TRUE);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Published'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(TRUE)
      ->setDisplayConfigurable('form', TRUE);
      
    $fields['uid']
      ->setLabel(t('Authored by'))
      ->setDescription(t('The user ID of the BCCOP operator.'))
      ->setRevisionable(TRUE)
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'author',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 5,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Certification name'))
      ->setDescription(t('The name of the Certification.'))
      ->setSettings(array(
        'default_value' => '',
        'max_length' => 255,
        'text_processing' => 0,
      ))
      ->setDisplayOptions('view', array(
        'label' => 'above',
        'type' => 'string',
        'weight' => -6,
      ))
      ->setDisplayOptions('form', array(
        'type' => 'string_textfield',
        'weight' => -6,
      ))
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['certification_year'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Certification validity year'))
      ->setDescription(t('The year for which this certification is valid'))
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE)
      ->setDefaultValue(TRUE)
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'datetime_default',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 5,
      ]);

    $fields['submissions'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Webform submissions'))
      ->setDescription(t('The webform submissions for this year\'s certification'))
      ->setRevisionable(TRUE)
      ->setTranslatable(FALSE)
      ->setDefaultValue(TRUE)
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setCardinality(\Drupal\Core\Field\FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED)
      ->setDisplayOptions('view', [
        'label' => 'above',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'weight' => 5,
      ]);    

    $fields['forms_access'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Forms access'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(FALSE)
      ->setDisplayConfigurable('form', TRUE);

    $fields['member_verified'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Member verified'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(FALSE)
      ->setDisplayConfigurable('form', TRUE);

    $fields['manual_submission'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Manual submission'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(FALSE)
      ->setDisplayConfigurable('form', TRUE);

    $fields['package_sent'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Package sent'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(FALSE)
      ->setDisplayConfigurable('form', TRUE);

    $fields['admin_processed'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Admin processed'))
      ->setRevisionable(TRUE)
      ->setTranslatable(TRUE)
      ->setDefaultValue(FALSE)
      ->setDisplayConfigurable('form', TRUE);

    return $fields;
  }
}