<?php

namespace Drupal\bccop_webforms;

use Drupal\Component\Utility\Html;
use Drupal\weaver_custom\Twig\WeaverIcon;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Helper methods for BCCOP webforms.
 */
class BCCOPWebformsService {

  public function __construct(
    #[Autowire(service: 'weaver_custom.twig.WeaverIcon')]
    protected WeaverIcon $weaverIcon,
  ) {}

  /**
   * Attaches a Flowbite tooltip to a form element.
   *
   * Sets the trigger attributes and appends the tooltip element after the
   * element. Flowbite (loaded by the bccop theme) shows it on hover/focus.
   *
   * @param array $element
   *   The form element, modified in place.
   * @param string $id
   *   A base for the tooltip ID; made unique per request.
   * @param string|\Stringable $text
   *   The tooltip text. Escaped on output.
   * @param string $placement
   *   Flowbite placement: top, right, bottom or left.
   */
  public function attachTooltip(array &$element, string $id, string|\Stringable $text, string $placement = 'top'): void {
    $tooltip_id = Html::getUniqueId('bccop-tooltip-' . $id);
    $element['#attributes']['data-tooltip-target'] = $tooltip_id;
    $element['#attributes']['data-tooltip-placement'] = $placement;
    $element['#attributes']['aria-describedby'] = $tooltip_id;
    $element['#suffix'] = ($element['#suffix'] ?? '')
      . '<div id="' . $tooltip_id . '" role="tooltip" class="tooltip invisible absolute z-10 inline-block max-w-xs rounded-base bg-dark px-3 py-2 text-sm font-medium text-white opacity-0 shadow-xs">'
      . Html::escape((string) $text)
      . '<div class="tooltip-arrow" data-popper-arrow></div></div>';
  }

  /**
   * Adds a Font Awesome icon to a submit button.
   *
   * Submit buttons are <input> elements, which can't hold HTML, so the icon
   * (from weaver_icon()) goes in a wrapper span and the bccop theme positions
   * it over the button (forms.css, .bccop-input-icon). The tooltip from
   * attachTooltip() stays after the span either way.
   *
   * @param array $element
   *   The submit element, modified in place.
   * @param string $icon
   *   Font Awesome icon name without the "fa-" prefix.
   * @param string $position
   *   'start' (before the text) or 'end' (after it).
   * @param array $attributes
   *   weaver_icon() attributes, e.g. ['type' => 'solid'].
   */
  public function attachIcon(array &$element, string $icon, string $position = 'start', array $attributes = []): void {
    $attributes['class'] = trim(($attributes['class'] ?? '') . ' bccop-input-icon__icon');
    $markup = (string) $this->weaverIcon->weaver_icon($icon, $attributes);
    $wrapper = '<span class="bccop-input-icon bccop-input-icon--' . Html::getClass($position) . '">';
    if ($position === 'end') {
      $element['#prefix'] = ($element['#prefix'] ?? '') . $wrapper;
      $element['#suffix'] = $markup . '</span>' . ($element['#suffix'] ?? '');
    }
    else {
      $element['#prefix'] = ($element['#prefix'] ?? '') . $wrapper . $markup;
      $element['#suffix'] = '</span>' . ($element['#suffix'] ?? '');
    }
  }

}
