<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;

/**
 * Theme hooks for BCCOP Certifications.
 */
class CertificationThemeHooks {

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

}
