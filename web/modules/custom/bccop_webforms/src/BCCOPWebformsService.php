<?php

namespace Drupal\bccop_webforms;

use Drupal\Component\Utility\Html;

/**
 * Helper methods for BCCOP webforms.
 */
class BCCOPWebformsService {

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

}
