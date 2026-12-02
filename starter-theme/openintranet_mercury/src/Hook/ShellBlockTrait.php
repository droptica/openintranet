<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\Hook;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\file\FileInterface;
use Drupal\image\ImageStyleInterface;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\media\MediaInterface;
use Drupal\user\UserInterface;

/**
 * Header and banner block variables (account avatar, banner image).
 *
 * Used by ContentHooks::preprocessBlock(): a theme implements a hook once.
 * The host class provides $entityTypeManager and $fileUrlGenerator.
 */
trait ShellBlockTrait {

  /**
   * Adds the avatar URL and initials of the current user for the account menu.
   */
  protected function addAccountMenuAvatar(array &$variables, UserInterface $account, CacheableMetadata $cacheability): void {
    $parts = $this->userNameParts($account, $cacheability);
    $initials = implode('', array_map(static fn (string $part): string => mb_substr($part, 0, 1), $parts));
    $variables['current_user_initials'] = mb_strtoupper($initials !== '' ? $initials : mb_substr((string) $account->getDisplayName(), 0, 1));
    $variables['current_user_avatar'] = NULL;
    if (!$account->hasField('user_picture') || $account->get('user_picture')->isEmpty()) {
      return;
    }
    $file = $account->get('user_picture')->entity;
    if ($file instanceof FileInterface) {
      $variables['current_user_avatar'] = $this->styledImageUrl($file->getFileUri(), ['user_l', 'thumbnail'], $variables);
    }
  }

  /**
   * Header search (search_content block_1): hidden label, icon submit.
   */
  protected function alterHeaderSearchForm(array &$form): void {
    if (($form['#id'] ?? NULL) !== 'views-exposed-form-search-content-block-1' || !isset($form['search_api_fulltext'])) {
      return;
    }
    $form['#attributes']['class'][] = 'header-search';
    $form['#attributes']['role'] = 'search';
    // Pages with their own search form have two search landmarks.
    $form['#attributes']['aria-label'] = $this->t('Site search');
    $form['search_api_fulltext']['#type'] = 'search';
    $form['search_api_fulltext']['#title'] = $this->t('Search');
    $form['search_api_fulltext']['#title_display'] = 'invisible';
    if (isset($form['actions']['submit'])) {
      $form['actions']['submit']['#value'] = $this->t('Search');
      $form['actions']['submit']['#theme_wrappers'] = ['input__submit__header_search'];
    }
  }

  /**
   * Returns the banner background image (src, srcset, width, height, alt).
   *
   * @return array{src: string, srcset: string, width: int|null, height: int|null, alt: string}|null
   *   The image data, or NULL without an accessible image.
   */
  protected function bannerImage(BlockContentInterface $block_content, array &$variables): ?array {
    if (!$block_content->hasField('field_background_media') || $block_content->get('field_background_media')->isEmpty()) {
      return NULL;
    }
    $media = $block_content->get('field_background_media')->entity;
    if (!$media instanceof MediaInterface) {
      return NULL;
    }
    $access = $media->access('view', NULL, TRUE);
    CacheableMetadata::createFromRenderArray($variables)->addCacheableDependency($media)->addCacheableDependency($access)->applyTo($variables);
    $source_field = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
    if (!$access->isAllowed() || !$source_field || !$media->hasField($source_field)) {
      return NULL;
    }
    $item = $media->get($source_field)->first();
    if (!$item instanceof ImageItem || !$item->entity instanceof FileInterface) {
      return NULL;
    }
    $uri = $item->entity->getFileUri();
    $width = $item->width ? (int) $item->width : NULL;
    $height = $item->height ? (int) $item->height : NULL;

    // Width-scaled styles keep the aspect ratio, so width/height stay valid.
    $srcset = [];
    $src = NULL;
    foreach (['cke_media_resize_large', 'cke_media_resize_xl'] as $style_id) {
      $style = $this->entityTypeManager->getStorage('image_style')->load($style_id);
      if (!$style instanceof ImageStyleInterface) {
        continue;
      }
      $dimensions = ['width' => $width, 'height' => $height];
      $style->transformDimensions($dimensions, $uri);
      $url = $this->fileUrlGenerator->transformRelative($style->buildUrl($uri));
      CacheableMetadata::createFromRenderArray($variables)->addCacheableDependency($style)->applyTo($variables);
      if (!empty($dimensions['width'])) {
        $srcset[] = $url . ' ' . $dimensions['width'] . 'w';
      }
      $src = $url;
    }
    $src ??= $this->fileUrlGenerator->generateString($uri);

    return [
      'src' => $src,
      'srcset' => implode(', ', $srcset),
      'width' => $width,
      'height' => $height,
      'alt' => (string) $item->alt,
    ];
  }

  /**
   * Returns the URL of the first existing image style, or the file URL.
   *
   * @param string $uri
   *   The image file URI.
   * @param string[] $style_ids
   *   Image style IDs in order of preference.
   * @param array $variables
   *   Template variables that collect the cache metadata.
   */
  protected function styledImageUrl(string $uri, array $style_ids, array &$variables): string {
    $generator = $this->fileUrlGenerator;
    foreach ($style_ids as $style_id) {
      $style = $this->entityTypeManager->getStorage('image_style')->load($style_id);
      if ($style instanceof ImageStyleInterface) {
        CacheableMetadata::createFromRenderArray($variables)->addCacheableDependency($style)->applyTo($variables);
        return $generator->transformRelative($style->buildUrl($uri));
      }
    }
    return $generator->generateString($uri);
  }

}
