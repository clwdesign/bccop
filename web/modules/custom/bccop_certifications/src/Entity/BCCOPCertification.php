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
use Drupal\pacs_members\BCCOPCertificationInterface;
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

