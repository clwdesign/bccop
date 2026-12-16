<?php

namespace Drupal\bccop_certifications\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Allows only one BCCOP certification per owner and certification year.
 */
#[Constraint(
  id: 'BCCOPUniqueOwnerYear',
  label: new TranslatableMarkup('One BCCOP certification per owner and year', [], ['context' => 'Validation']),
  type: ['entity:bccop_certification'],
)]
class UniqueOwnerYearConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = '%user already has a BCCOP certification for %year.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
