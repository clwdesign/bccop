<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\bccop_certifications\Entity\BCCOPCertification;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\node\NodeInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Webform hooks for BCCOP Certifications.
 */
class WebformHooks {

  /**
   * Implements hook_webform_submission_insert().
   *
   * Adds a new submission (draft or completed) made from a certification form
   * node to its owner's active-year certification, unless that certification
   * already has one for the webform.
   */
  #[Hook('webform_submission_insert')]
  public function linkToCertification(WebformSubmissionInterface $submission): void {
    $node = $submission->getSourceEntity();
    if (!$node instanceof NodeInterface
      || !$node->hasField('field_bccop_form_section')
      || $node->get('field_bccop_form_section')->isEmpty()) {
      return;
    }
    $certification = BCCOPCertification::loadActiveForOwner((int) $submission->getOwnerId());
    if (!$certification || $certification->submissionFor($submission->bundle())) {
      return;
    }
    $certification->get('submissions')->appendItem($submission->id());
    $certification->save();
  }

}
