<?php

namespace Drupal\weaver_custom\Twig;

use Drupal\Core\Render\RendererInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Twig\Extension\ExtensionInterface;

/**
 * Class DefaultService.
 *
 * @package Drupal\weaver_custom
 */
class WeaverIcon extends AbstractExtension implements ExtensionInterface {

  public function __construct(
    protected RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   * This function must return the name of the extension. It must be unique.
   */
  public function getName() {
    return 'weaver_icon';
  }

  /**
   * In this function we can declare the extension function
   */
  public function getFunctions() {
    return [
      new TwigFunction(
        'weaver_icon',
        [$this, 'weaver_icon'],
        ['is_safe' => ['html']],
      )];
  }

  /**
   * The php function to load all the necessary variables
   */
  public function weaver_icon(string $icon, array $attributes=[]) {

    // set some defaults
    $attributes['class'] = (isset($attributes['class'])) ? $attributes['class'] : '';
    $attributes['fixed'] = (isset($attributes['fixed'])) ? 'fa-fw' : '';
    $attributes['padding'] = (isset($attributes['padding'])) ? $attributes['padding'] : '';
    $attributes['size'] = (isset($attributes['size'])) ? 'fa-' . $attributes['size'] : 'fa-1x';

    // if type is 'weaver'
    if (strpos($icon, 'weaver-') === 0) {
      $attributes['type'] = 'kit';
    } else if (isset($attributes['type'])) {
      if ($attributes['type'] == 'weaver') {
        $attributes['type'] = 'kit';
      } else {
        $attributes['type'] = '-' . $attributes['type'];
      }
    } else {
      $attributes['type'] = '-regular';
    }

    switch ($icon) {

      case 'facebook':
      case 'instagram':
      case 'linkedin':
      case 'twitter':
      case 'whatsapp':
      case 'youtube':
      case 'app-store':
      case 'google-play':
        $attributes['type'] = '-brands';
        break;
    }

    $renderable = [
      '#theme' => 'weaver_icon',
      '#icon' => $icon,
      '#attributes' => $attributes,
    ];

    $rendered = $this->renderer->renderInIsolation($renderable);

    return $rendered;
  }
}
