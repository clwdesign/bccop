<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;

/**
 * Theme hooks for BCCOP Certifications.
 */
class CertificationThemeHooks {

  public function __construct(
    protected VerificationSync $verificationSync,
  ) {}

  /**
   * Implements hook_theme().
   *
   * Lets themes override bccop-certification.html.twig.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'bccop_certification' => [
        'render element' => 'elements',
        'initial preprocess' => static::class . ':preprocessCertification',
      ],
    ];
  }

  /**
   * Prepares variables for bccop-certification.html.twig.
   */
  public function preprocessCertification(array &$variables): void {
    $variables['bccop_certification'] = $variables['elements']['#bccop_certification'];
    $variables['view_mode'] = $variables['elements']['#view_mode'];
    $variables['content'] = [];
    foreach (Element::children($variables['elements']) as $key) {
      $variables['content'][$key] = $variables['elements'][$key];
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for bccop-certification.html.twig.
   *
   * Adds the same status values as user.html.twig, for this certification,
   * and formsBySection (see BCCOPCertification::formsBySection()).
   */
  #[Hook('preprocess_bccop_certification')]
  public function preprocessStatus(array &$variables): void {
    $variables += $variables['bccop_certification']->statusFlags($this->verificationSync->activeYear());
    $variables['formsBySection'] = $variables['bccop_certification']->formsBySection();
    $variables['#cache']['tags'][] = 'config:bccop_certifications.settings';
    $variables['#cache']['tags'][] = 'node_list';
  }

}
