<?php

namespace Drupal\weaver_custom\Plugin\Filter;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds an icon next to external links in text.
 */
#[Filter(
  id: 'weaver_external_link_filter',
  title: new TranslatableMarkup('External Link Filter'),
  type: FilterInterface::TYPE_TRANSFORM_REVERSIBLE,
  description: new TranslatableMarkup('Adds icon next to any external links within text. Should go near the end of all filters.'),
)]
class WeaverExternalLinkFilter extends FilterBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition
  ) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
    );
  }

  public function process($text, $langcode) {
    global $base_url;

    if (!$text) {
      return new FilterProcessResult($text);
    }

    $new_text = $text;

    // makes sure formatting stays same
    $dom = new \DOMDocument('1.0', 'utf-8');
    @$dom->loadHTML(mb_convert_encoding($text, 'HTML-ENTITIES', 'UTF-8'));
    $dom->encoding = 'utf-8';

    // get any <a> tags and check if they are external links
    $elements = $dom->getElementsByTagName('a');

    foreach ($elements as $element) {
      $href = $element->getAttribute('href');

      // External: Drupal treats it as external, and it isn't a full URL to this site.
      if (!$this->isExternalLink($href, $base_url)) {
        continue;
      }

      $new_element = $element;
      $new_element->setAttribute('target', '_blank');
      $new_element = $this->addClasses($href, $element);
      $new_element = $this->appendIcon($dom, $new_element);

      $replace = $new_element;
      $element->parentNode->replaceChild($replace, $element);
    }

    $new_text = $dom->saveHTML();

    return new FilterProcessResult($new_text);
  }

  /**
   * Whether a link points away from this site.
   *
   * UrlHelper::isExternal() also returns TRUE for links without a host, such
   * as mailto: and tel:. Those stay external, as before; externalIsLocal()
   * would throw an exception for them, so it only checks links with a host.
   */
  private function isExternalLink(string $href, string $base_url): bool {
    if ($href === '' || !UrlHelper::isExternal($href)) {
      return FALSE;
    }
    if (!parse_url($href, PHP_URL_HOST)) {
      return TRUE;
    }
    return !UrlHelper::externalIsLocal($href, $base_url);
  }

  private function addClasses(string $href, \DOMElement $element) {

    $existing_classes = $element->getAttribute('class');

    $element->setAttribute('class', $existing_classes . ' weaver-link-icon weaver-external-link');
    return $element;
  }

  /**
   * Wraps the link's last word and the icon in a span that won't line-break.
   *
   * Works on the last visible text anywhere inside the link, so text inside
   * styled wrappers (<span>, <strong>…) keeps its styling and nothing else in
   * the link is moved or removed. Links without text (e.g. images) get the
   * icon appended at the end. The theme styles .weaver-link-nowrap.
   */
  private function appendIcon(\DOMDocument $dom, \DOMElement $element) {
    $icon = $this->createIcon($dom, $element);

    // Last non-blank text node inside the link, at any depth.
    $text_nodes = (new \DOMXPath($dom))->query('.//text()[normalize-space()]', $element);
    $text_node = $text_nodes->length ? $text_nodes->item($text_nodes->length - 1) : NULL;

    // Split into: everything before the last word, the last word, and any
    // trailing whitespace.
    if (!$text_node || !preg_match('/^(.*\s)?(\S+)(\s*)$/su', $text_node->nodeValue, $parts)) {
      $element->appendChild($icon);
      return $element;
    }
    [, $before, $last_word, $after] = $parts + ['', '', '', ''];

    $nowrap = $dom->createElement('span');
    $nowrap->setAttribute('class', 'weaver-link-nowrap');
    $nowrap->appendChild($dom->createTextNode($last_word));
    $nowrap->appendChild($icon);

    $parent = $text_node->parentNode;
    if ($before !== '') {
      $parent->insertBefore($dom->createTextNode($before), $text_node);
    }
    $parent->insertBefore($nowrap, $text_node);
    if ($after !== '') {
      $parent->insertBefore($dom->createTextNode($after), $text_node);
    }
    $parent->removeChild($text_node);

    return $element;
  }

  private function createIcon(\DOMDocument $dom, \DOMElement $element) {
    $href = $element->getAttribute('href');

    $icon = $dom->createElement('i');

    $classes = 'fa-light fa-xs fa-arrow-up-right-from-square';
    $icon->setAttribute('class', $classes);

    return $icon;
  }

}
