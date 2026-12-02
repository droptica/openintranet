<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * Implements internal callbacks to help with rendering certain SDCs.
 */
final class RenderCallbacks implements TrustedCallbackInterface {

  /**
   * Pre-render callback for SDC elements.
   *
   * @param array $element
   *   The element being rendered.
   *
   * @return array
   *   The modified element.
   */
  public static function preRenderComponent(array $element): array {
    // In the hero-blog component, convert a UNIX timestamp into a string that
    // can be passed to strtotime() by Twig's date filter.
    if ($element['#component'] === 'openintranet_mercury:hero-blog' && isset($element['#props']['date']) && is_int($element['#props']['date'])) {
      $element['#props']['date'] = date('Y-m-d', $element['#props']['date']);
    }
    return $element;
  }

  /**
   * Post-render callback: the first lazy image of the markup loads eagerly.
   *
   * @param string|\Stringable $markup
   *   The rendered children.
   * @param array $element
   *   The element; #oi_fetchpriority adds fetchpriority="high".
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   The markup with the first loading="lazy" replaced (an empty row stays
   *   an empty string: Markup::create('') returns '').
   *
   * @see \Drupal\openintranet_mercury\Hook\NewsCardTrait::newsListEagerImages()
   */
  public static function eagerFirstImage(string|\Stringable $markup, array $element): MarkupInterface|string {
    $replacement = 'loading="eager"' . (empty($element['#oi_fetchpriority']) ? '' : ' fetchpriority="high"');
    $markup = (string) $markup;
    return Markup::create(preg_replace('/loading="lazy"/', $replacement, $markup, 1) ?? $markup);
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRenderComponent', 'eagerFirstImage'];
  }

}
