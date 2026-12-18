<?php

namespace Drupal\weaver_custom\Twig;

use Drupal\core\Render\Markup;
use Drupal\node\Entity\Node;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Class DefaultService.
 *
 * @package Drupal\weaver_custom
 */
class WeaverExternalLinkCheck extends AbstractExtension {

  /**
   * {@inheritdoc}
   * This function must return the name of the extension. It must be unique.
   */
  public function getName() {
    return 'weaver_external_link_check';
  }

  /**
   * In this function we can declare the extension function
   */
  public function getFunctions() {
    return [
      new TwigFunction(
        'weaver_external_link_check', 
        [$this, 'weaver_external_link_check'],
        ['is_safe' => ['html']],
      )];
  }

  public function weaver_external_link_check(string $url) {
    global $base_url;

    if ($url == '') {
      return FALSE;
    }

    if (strpos($url, '/') !== 0 && strpos($url, $base_url) !== 0 && strpos($url, '#') !== 0) {
      return TRUE;
    }
  
    return FALSE;
  }
}
