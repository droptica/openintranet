<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;
use Drupal\openintranet_mercury\RenderCallbacks;

/**
 * Prepares the news card (components/news-card) props for node teasers.
 *
 * Used by ContentHooks::preprocessNode(). Expects the entityTypeManager,
 * renderer, dateFormatter, fileUrlGenerator and container properties of that
 * class.
 */
trait NewsCardTrait {

  /**
   * Bundles rendered as news cards in the teaser view modes.
   */
  protected static array $newsCardBundles = ['article', 'page'];

  /**
   * Teaser view modes rendered as news cards, with the card heading level.
   *
   * The news page lists teasers under the page h1; the front page lists
   * block teasers under the "News" h2.
   */
  protected static array $newsCardViewModes = [
    'teaser' => 2,
    'block_teaser' => 3,
  ];

  /**
   * Image styles used for the card image srcset, smallest first.
   */
  protected static array $newsCardImageStyles = ['all_news_teaser', 'news_teaser'];

  /**
   * Sets the news_card variable when the node renders as a news card.
   */
  protected function newsCard(array &$variables, NodeInterface $node): void {
    $view_mode = $variables['view_mode'] ?? '';
    if (!in_array($node->bundle(), static::$newsCardBundles, TRUE) || !isset(static::$newsCardViewModes[$view_mode])) {
      return;
    }

    $display = EntityViewDisplay::collectRenderDisplay($node, $view_mode);
    $this->renderer->addCacheableDependency($variables, $display);
    $variables['#cache']['contexts'][] = 'timezone';

    $card = [
      'heading_level' => static::$newsCardViewModes[$view_mode],
      'date' => $this->dateFormatter->format($node->getCreatedTime(), 'custom', 'c'),
      'summary' => $this->newsCardSummary($node, $display),
      'image' => NULL,
      'image_srcset' => NULL,
      // Card widths: /news grid ~25rem from md; front page column ~40rem.
      'image_sizes' => $view_mode === 'block_teaser'
        ? '(min-width: 64rem) 40rem, 100vw'
        : '(min-width: 48rem) 25rem, 100vw',
    ];
    if ($display->getComponent('field_background_image')) {
      $card = array_merge($card, $this->newsCardImage($variables, $node));
    }
    $variables['news_card'] = $card;

    // Bookmark toggle in the card footer. The flag field is not part of the
    // teaser displays; the link builder returns nothing for bundles the flag
    // does not apply to and checks the flag access itself.
    $variables['news_card_bookmark'] = NULL;
    if ($this->container->has('flag.link_builder')) {
      $variables['news_card_bookmark'] = [
        '#lazy_builder' => [
          'flag.link_builder:build',
          ['node', $node->id(), 'bookmark', $view_mode],
        ],
        '#create_placeholder' => TRUE,
      ];
    }
  }

  /**
   * Returns the plain-text summary trimmed as configured in the display.
   */
  protected function newsCardSummary(NodeInterface $node, EntityViewDisplayInterface $display): ?string {
    foreach (['field_intro', 'body'] as $field_name) {
      $component = $display->getComponent($field_name);
      if (!$component || !$node->hasField($field_name) || $node->get($field_name)->isEmpty() || !$node->get($field_name)->access('view')) {
        continue;
      }
      $item = $node->get($field_name)->first();
      $summary = $field_name === 'body' ? (string) $item?->get('summary')->getValue() : '';
      $value = $summary !== '' ? $summary : $item?->get('value')->getValue();
      $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5)));
      if ($text === '') {
        continue;
      }
      $length = (int) ($component['settings']['trim_length'] ?? 0);
      return $length > 0 ? Unicode::truncate($text, $length, TRUE, TRUE) : $text;
    }
    return NULL;
  }

  /**
   * Returns the card image props from the background image media.
   */
  protected function newsCardImage(array &$variables, NodeInterface $node): array {
    $field = $node->get('field_background_image');
    $media = $field->entity;
    if (!$media instanceof MediaInterface) {
      return [];
    }
    // Bubble the media and both access results before deciding: a card built
    // while the media is unpublished must refresh when it is published.
    $access = $field->access('view', NULL, TRUE)->andIf($media->access('view', NULL, TRUE));
    $this->renderer->addCacheableDependency($variables, $media);
    $this->renderer->addCacheableDependency($variables, $access);
    if (!$access->isAllowed()) {
      return [];
    }
    $source_field = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
    if (!$source_field || !$media->hasField($source_field) || $media->get($source_field)->isEmpty()) {
      return [];
    }
    $item = $media->get($source_field)->first();
    $file = $item instanceof ImageItem ? $item->entity : NULL;
    if (!$file instanceof FileInterface) {
      return [];
    }
    $this->renderer->addCacheableDependency($variables, $file);

    $candidates = [];
    $largest = NULL;
    $styles = $this->entityTypeManager->getStorage('image_style')->loadMultiple(static::$newsCardImageStyles);
    foreach (static::$newsCardImageStyles as $style_id) {
      $style = $styles[$style_id] ?? NULL;
      if (!$style instanceof ImageStyleInterface) {
        continue;
      }
      $this->renderer->addCacheableDependency($variables, $style);
      $dimensions = ['width' => $item->width, 'height' => $item->height];
      $style->transformDimensions($dimensions, $file->getFileUri());
      $url = $this->fileUrlGenerator->transformRelative($style->buildUrl($file->getFileUri()));
      if ($dimensions['width']) {
        $candidates[] = $url . ' ' . $dimensions['width'] . 'w';
      }
      $largest = ['src' => $url] + $dimensions;
    }
    if (!$largest) {
      return [];
    }

    return [
      'image' => [
        'src' => $largest['src'],
        'alt' => (string) $item->alt,
        'width' => $largest['width'],
        'height' => $largest['height'],
      ],
      'image_srcset' => count($candidates) > 1 ? implode(', ', $candidates) : NULL,
    ];
  }

  /**
   * Loads the images of the first row of a news listing eagerly.
   *
   * The card template prints loading="lazy" (teasers are render cached per
   * node, not per position). The first row of the /news grid is above the
   * fold and its first image is the LCP, so those rows get a #post_render
   * wrapper (not cached itself; the view output is cached per display) that
   * switches the image to eager, and the first one to fetchpriority=high.
   * One-column lists (front page) only get the first card eager: it starts
   * above the fold at 390 and 1280 px, but the banner is the LCP there.
   *
   * @param array $variables
   *   The views_view_grid_responsive variables.
   */
  protected function newsListEagerImages(array &$variables): void {
    $columns = (int) ($variables['options']['columns'] ?? 1);
    $eager = max(1, $columns);
    $index = 0;
    foreach (array_keys($variables['items'] ?? []) as $id) {
      if ($index >= $eager) {
        break;
      }
      $variables['items'][$id]['content'] = [
        'row' => $variables['items'][$id]['content'],
        '#post_render' => [[RenderCallbacks::class, 'eagerFirstImage']],
        '#oi_fetchpriority' => $index === 0 && $columns > 1,
      ];
      $index++;
    }
  }

}
