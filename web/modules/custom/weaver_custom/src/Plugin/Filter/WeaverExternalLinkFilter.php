<?php

namespace Drupal\weaver_custom\Plugin\Filter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\pmpl_custom\Service\PMPLCustomService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @Filter(
 *   id = "weaver_external_link_filter",
 *   title = @Translation("External Link Filter"),
 *   description = @Translation("Adds icon next to any external links within text. Should go near the end of all filters."),
 *   type = Drupal\filter\Plugin\FilterInterface::TYPE_TRANSFORM_REVERSIBLE,
 * )
 */
class WeaverExternalLinkFilter extends FilterBase implements ContainerFactoryPluginInterface {

	protected $pmplService;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    PMPLCustomService $pmpl_service
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->pmplService = $pmpl_service;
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
      $container->get('pmpl_custom.service')
    );
  }

	public function process($text, $langcode) {
		global $base_url;

		if (!$text) {
			return new FilterProcessResult($text);
		}

		$weaver_helper = \Drupal::service('weaver_custom.helper');

		$new_text = $text;

		// makes sure formatting stays same
		$dom = new \DOMDocument('1.0', 'utf-8');
		@$dom->loadHTML(mb_convert_encoding($text, 'HTML-ENTITIES', 'UTF-8'));
		$dom->encoding = 'utf-8';

		// get any <a> tags and check if they are external links
		$elements = $dom->getElementsByTagName('a');

		foreach ($elements as $element) {
    	$href = $element->getAttribute('href');

    	// is external if first character is not / and doesn't start with $base_url
      if (!$weaver_helper->checkIfExternalLink($href)) {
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

	private function addClasses(string $href, \DOMElement $element) {

		$existing_classes = $element->getAttribute('class');

		if ($this->pmplService->checkIfCatalogueLink($href)) {
			$element->setAttribute('class', $existing_classes . ' pmpl-link-icon pmpl-catalogue-link');
			return $element;
		}

		$element->setAttribute('class', $existing_classes . ' pmpl-link-icon pmpl-external-link');
		return $element;
	}

	// grab the last word in the link text and wrap it in a <span> with the icon to keep from breaking line apart
	// need to check that link text is not also wrapped in a tag like <span> with styling
	private function appendIcon(\DOMDocument $dom, \DOMElement $element) {
		$icon = $this->createIcon($dom, $element);

		// check if there is a wrapper within the <a>
		$wrapper = $element->firstElementChild;
		$text = $wrapper ? $wrapper->textContent : $element->textContent;
		$last_word_start = strrpos($text, ' ');

		if ($last_word_start == FALSE) {
			$element->appendChild($icon);
			return $element;
		}

		// $last_word = substr($text, ($last_word_start + 1));

		// $last_word_span = $dom->createElement('span');
		// $last_word_span->setAttribute('class', 'inline-flex items-center');
		// $last_word_span->textContent = $last_word;
  	// $last_word_span->appendChild($icon);

  	if ($wrapper) {
	  	// $wrapper->textContent = str_replace($last_word, '', $text);
  		$wrapper->appendChild($icon);
	    while ($element->hasChildNodes()) {
        $element->removeChild($element->firstChild);
	    }
      $element->appendChild($wrapper);
		} else {
	  	// $element->textContent = str_replace($last_word, '', $element->textContent);
			$element->appendChild($icon);
		}			

  	return $element;
	}

	private function createIcon(\DOMDocument $dom, \DOMElement $element) {
  	$href = $element->getAttribute('href');

		$icon = $dom->createElement('i');

  	$classes = $this->pmplService->getExternalOrCatalogueIconClasses($href);
		$icon->setAttribute('class', $classes);

		return $icon;
	}

}
