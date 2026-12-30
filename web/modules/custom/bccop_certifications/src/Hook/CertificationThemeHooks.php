<?php

namespace Drupal\bccop_certifications\Hook;

use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;

/**
 * Theme hooks for BCCOP Certifications.
 */
class CertificationThemeHooks {

  public function __construct(
    protected VerificationSync $verificationSync,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_theme().
   *
   * Lets themes override bccop-certification.html.twig and
   * bccop-form-link.html.twig (a link to one certification form).
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'bccop_certification' => [
        'render element' => 'elements',
        'initial preprocess' => static::class . ':preprocessCertification',
      ],
      'bccop_form_link' => [
        'variables' => [
          'color' => NULL,
          'form_title' => NULL,
          'icon' => NULL,
          'status' => NULL,
          'text' => NULL,
          'url' => NULL,
        ],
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
   * and formsBySection (see BCCOPCertification::formsBySection()). Each form
   * also gets a link render array (bccop-form-link.html.twig) styled by its
   * status type from bccop_civicrm.settings.
   */
  #[Hook('preprocess_bccop_certification')]
  public function preprocessStatus(array &$variables): void {
    $certification = $variables['bccop_certification'];
    $variables += $certification->statusFlags($this->verificationSync->activeYear());

    $status_types = $this->configFactory->get('bccop_civicrm.settings')->get('status_types') ?? [];
    $sections = $certification->formsBySection();
    foreach ($sections as $section => $forms) {
      foreach ($forms as $i => $form) {
        $type = $status_types[$form['status']] ?? [];
        $sections[$section][$i]['link'] = [
          '#theme' => 'bccop_form_link',
          '#color' => $type['color'] ?? NULL,
          '#form_title' => $form['title'],
          '#icon' => $type['icon'] ?? NULL,
          '#status' => $form['status'],
          '#text' => $type['description'] ?? NULL,
          '#url' => $form['url'],
        ];
      }
    }
    $variables['formsBySection'] = $sections;

    $variables['#cache']['tags'][] = 'config:bccop_certifications.settings';
    $variables['#cache']['tags'][] = 'config:bccop_civicrm.settings';
    $variables['#cache']['tags'][] = 'node_list';
    $variables['#cache']['tags'][] = 'webform_submission_list';
  }

}
