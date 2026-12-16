<?php

namespace Drupal\bccop_certifications;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Url;

/**
 * Provides a list controller for pacs_period entity.
 *
 * @ingroup bccop_certifications
 */
class BCCOPCertificationListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * We override ::render() so that we can add our own content above the table.
   * parent::render() is where EntityListBuilder creates the table using our
   * buildHeader() and buildRow() implementations.
   */
  public function render() {
    $build['description'] = [
      '#markup' => $this->t('You can manage the fields on the <a href="@adminlink">BCCOP Certification admin page</a>.', array(
        '@adminlink' => \Drupal::urlGenerator()
          ->generateFromRoute('bccop_certifications.bccop_certification_settings'),
      )),
    ];

    $build += parent::render();
    return $build;
  }

  /**
   * {@inheritdoc}
   *
   * Building the header and content lines for the bccop_certification list
   *
   * Calling the parent::buildHeader() adds a column for the possible actions
   * and inserts the 'edit' and 'delete' links as defined for the entity type.
   */
  public function buildHeader() {
    // $header['member'] = $this->t('Enterprise Name');
    $header['id'] = $this->t('BCCOP Certification ID');
    $header['certification_year'] = $this->t('Year');

    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /* @var $entity \Drupal\bccop_certifications\Entity\BCCOPCertification */
    $row['id'] = $entity->id();
    $row['certification_year'] = $entity->get('certification_year')->getString();

    return $row + parent::buildRow($entity);
  }

}