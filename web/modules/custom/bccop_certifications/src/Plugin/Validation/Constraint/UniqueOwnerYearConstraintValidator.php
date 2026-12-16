<?php

namespace Drupal\bccop_certifications\Plugin\Validation\Constraint;

use Drupal\bccop_certifications\BCCOPCertificationInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the BCCOPUniqueOwnerYear constraint.
 */
class UniqueOwnerYearConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $entity, Constraint $constraint): void {
    if (!$entity instanceof BCCOPCertificationInterface || !$entity->findOwnerYearDuplicate()) {
      return;
    }

    $this->context->buildViolation($constraint->message)
      ->setParameter('%user', $entity->getOwner()?->getDisplayName() ?? (string) $entity->getOwnerId())
      ->setParameter('%year', (string) $entity->get('certification_year')->value)
      // Shown on the year field; members don't see that field, so for them the
      // message appears at the top of the form.
      ->atPath('certification_year')
      ->addViolation();
  }

}
