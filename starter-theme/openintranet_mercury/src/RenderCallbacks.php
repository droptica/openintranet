<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * Render callbacks of the theme (trusted callbacks for #post_render).
 */
final class RenderCallbacks implements TrustedCallbackInterface {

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
    return ['eagerFirstImage'];
  }

}
