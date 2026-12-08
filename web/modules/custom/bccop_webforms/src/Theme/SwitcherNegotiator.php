<?php
/**
 * @file
 * Contains \Drupal\bccop_webforms\Theme\SwitcherNegotiator
 */

namespace Drupal\bccop_webforms\Theme;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Theme\ThemeNegotiatorInterface;

class SwitcherNegotiator implements ThemeNegotiatorInterface
{
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $route_match)
  {
    // dpm($route_match);

    switch ($route_match->getRouteName()) {
      case 'entity.node.webform_submission.canonical':
      case 'entity.node.webform_submission.edit_form':
      case 'entity.webform_submission.canonical':
      case 'entity.webform_submission.edit_form':
        return true;
    }

    // apply default theme
    return false;
  }

  /**
   * {@inheritdoc}
   */
  public function determineActiveTheme(RouteMatchInterface $route_match)
  {
    // Return the site's default frontend theme
    return $this->configFactory->get('system.theme')->get('default');
  }
}
