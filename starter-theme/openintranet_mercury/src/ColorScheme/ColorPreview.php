<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\ColorScheme;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Builds the live preview of the colour settings (theme settings form).
 *
 * The tokens come from ColorTokens (the single source of the algorithm), so
 * the preview shows exactly what the site will print. Static, because the
 * form's Ajax callback is static and the form renders in the admin theme.
 */
final class ColorPreview {

  /**
   * HTML id of the live region the Ajax callback fills.
   */
  public const WRAPPER_ID = 'oi-color-preview';

  /**
   * The colour a submission asks for: the hex field, else the picker.
   *
   * Mirrors the form validation: the text field wins when it was changed
   * (it is the only control a keyboard user types in), else the picker
   * (without JavaScript the two are not kept in sync).
   *
   * @param array $input
   *   The raw user input of the form.
   * @param string $saved
   *   The saved custom colour (#rrggbb or '').
   */
  public static function submittedColor(array $input, string $saved): string {
    $text = trim((string) ($input['custom_color'] ?? ''));
    $picker = ColorTokens::normalize((string) ($input['custom_color_picker'] ?? ''));
    if (($text === '' || strtolower($text) === $saved) && $picker !== NULL) {
      return $picker;
    }
    return $text;
  }

  /**
   * Builds the content of the live region.
   *
   * @param string $scheme
   *   The selected scheme id.
   * @param string $hex
   *   The requested custom colour, as typed (validated here).
   * @param array{id: string, label: \Drupal\Core\StringTranslation\TranslatableMarkup|string, custom_color: string} $saved
   *   The saved scheme, its label and the saved custom colour.
   * @param array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string> $labels
   *   Scheme id => label.
   */
  public static function build(string $scheme, string $hex, array $saved, array $labels): array {
    $build = [];
    $saved_text = $saved['id'] === 'custom' && $saved['custom_color'] !== ''
      ? new TranslatableMarkup('Saved now: @scheme @hex. The site changes when you save the configuration.', [
        '@scheme' => $saved['label'],
        '@hex' => $saved['custom_color'],
      ])
      : new TranslatableMarkup('Saved now: @scheme. The site changes when you save the configuration.', ['@scheme' => $saved['label']]);

    if ($scheme === 'custom') {
      $normalized = ColorTokens::normalize($hex);
      if ($normalized === NULL) {
        $build['title'] = self::title(new TranslatableMarkup('Preview: custom colour'));
        $build['error'] = [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#attributes' => ['class' => ['oi-color-preview__error']],
          '#value' => $hex === ''
            ? new TranslatableMarkup('Enter a brand colour as a six-digit hex code, e.g. #0f766e.')
            : new TranslatableMarkup('"@value" is not a six-digit hex code such as #0f766e. Nothing to preview.', ['@value' => mb_substr($hex, 0, 20)]),
        ];
        $build['saved'] = self::note($saved_text);
        return $build;
      }
      $result = ColorTokens::fromHex($normalized);
      $title = new TranslatableMarkup('Preview: @hex', ['@hex' => $normalized]);
    }
    else {
      $result = ColorTokens::preset($scheme) ?? ColorTokens::preset('openintranet');
      $title = new TranslatableMarkup('Preview: @scheme (@hex)', [
        '@scheme' => $labels[$scheme] ?? $scheme,
        '@hex' => $result['tokens']['oi-brand-500'],
      ]);
    }
    $tokens = $result['tokens'];

    $build['title'] = self::title($title);
    $build['swatches'] = self::swatches($tokens);
    $build['ratios'] = [
      '#theme' => 'item_list',
      '#title' => new TranslatableMarkup('Contrast (WCAG 2.2 AA)'),
      '#items' => self::ratioItems($result['ratios']),
      '#attributes' => ['class' => ['oi-color-preview__ratios']],
    ];
    $messages = self::adjustmentMessages($result['adjustments']);
    if ($messages) {
      $build['adjustments'] = [
        '#theme' => 'item_list',
        '#title' => new TranslatableMarkup('Corrections'),
        '#items' => $messages,
        '#attributes' => ['class' => ['oi-color-preview__adjustments']],
      ];
    }
    $build['card'] = self::card($tokens);
    $build['saved'] = self::note($saved_text);
    return $build;
  }

  /**
   * Messages for the corrections ColorTokens made to reach AA.
   *
   * @param list<array{token: string, from: string, to: string, ratio: float, reason: string}> $adjustments
   *   The adjustments of ColorTokens::fromHex().
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   One message per adjustment.
   */
  public static function adjustmentMessages(array $adjustments): array {
    $messages = [];
    foreach ($adjustments as $adjustment) {
      $args = [
        '@from' => $adjustment['from'],
        '@to' => $adjustment['to'],
        '@ratio' => number_format($adjustment['ratio'], 2),
      ];
      $messages[] = match ($adjustment['token'] . ':' . $adjustment['reason']) {
        'primary:darkened' => new TranslatableMarkup('Button colour darkened from @from to @to so white text reaches @ratio:1.', $args),
        'primary:lightened' => new TranslatableMarkup('Button colour lightened from @from to @to so dark text reaches @ratio:1.', $args),
        'ring:ink' => new TranslatableMarkup('@from is too light for a focus ring on white: the ring uses @to (@ratio:1).', $args),
        default => new TranslatableMarkup('Link and text colour darkened from @from to @to to reach @ratio:1 on light surfaces.', $args),
      };
    }
    return $messages;
  }

  /**
   * Contrast pairs shown in the preview: ColorTokens key => [label, minimum].
   *
   * @return array<string, array{\Drupal\Core\StringTranslation\TranslatableMarkup, float}>
   *   The pairs.
   */
  public static function ratioLabels(): array {
    return [
      'primary-foreground on primary' => [
        new TranslatableMarkup('Button text on the button colour'),
        ColorTokens::TEXT_RATIO,
      ],
      'primary-foreground on primary-hover' => [
        new TranslatableMarkup('Button text on the hover colour'),
        ColorTokens::TEXT_RATIO,
      ],
      'ink on card' => [
        new TranslatableMarkup('Links on white'),
        ColorTokens::TEXT_RATIO,
      ],
      'ink on background' => [
        new TranslatableMarkup('Links on the page background'),
        ColorTokens::TEXT_RATIO,
      ],
      'ink on secondary' => [
        new TranslatableMarkup('Links on the soft background'),
        ColorTokens::TEXT_RATIO,
      ],
      'ink on accent' => [
        new TranslatableMarkup('Brand text on highlights'),
        ColorTokens::TEXT_RATIO,
      ],
      'ring on card' => [
        new TranslatableMarkup('Focus ring on white'),
        ColorTokens::UI_RATIO,
      ],
      'ring on background' => [
        new TranslatableMarkup('Focus ring on the page background'),
        ColorTokens::UI_RATIO,
      ],
    ];
  }

  /**
   * Text items "label: ratio (minimum)".
   *
   * @param array<string, float> $ratios
   *   ColorTokens ratios.
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The items.
   */
  private static function ratioItems(array $ratios): array {
    $items = [];
    foreach (self::ratioLabels() as $key => [$label, $minimum]) {
      if (!isset($ratios[$key])) {
        continue;
      }
      $args = [
        '@label' => $label,
        '@ratio' => number_format($ratios[$key], 2),
        '@minimum' => number_format($minimum, 1),
      ];
      $items[] = $ratios[$key] >= $minimum
        ? new TranslatableMarkup('@label: @ratio:1 (needs @minimum:1)', $args)
        : new TranslatableMarkup('@label: @ratio:1, below the @minimum:1 minimum', $args);
    }
    return $items;
  }

  /**
   * The preview heading.
   */
  private static function title(TranslatableMarkup $title): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'h2',
      '#value' => $title,
      '#attributes' => ['class' => ['oi-color-preview__title']],
    ];
  }

  /**
   * A small note under the preview.
   */
  private static function note(TranslatableMarkup $text): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $text,
      '#attributes' => ['class' => ['oi-color-preview__saved']],
    ];
  }

  /**
   * Swatches with their role and hex value as text.
   *
   * @param array<string, string> $tokens
   *   Scheme tokens.
   */
  private static function swatches(array $tokens): array {
    $roles = [
      'oi-brand-500' => new TranslatableMarkup('Button'),
      'oi-brand-600' => new TranslatableMarkup('Hover'),
      'oi-brand-ink' => new TranslatableMarkup('Links'),
      'oi-brand-ring' => new TranslatableMarkup('Focus ring'),
      'oi-brand-100' => new TranslatableMarkup('Highlight'),
      'oi-page' => new TranslatableMarkup('Page'),
    ];
    $items = [];
    foreach ($roles as $token => $label) {
      $hex = ColorTokens::normalize($tokens[$token] ?? '');
      if ($hex === NULL) {
        continue;
      }
      $items[] = [
        '#type' => 'inline_template',
        '#template' => '<span class="oi-scheme-swatch" style="background-color: {{ hex }}" aria-hidden="true"></span><span>{{ label }} <code>{{ hex }}</code></span>',
        '#context' => ['hex' => $hex, 'label' => $label],
      ];
    }
    return [
      '#theme' => 'item_list',
      '#items' => $items,
      '#attributes' => ['class' => ['oi-color-preview__swatches']],
    ];
  }

  /**
   * A sample card painted with the computed tokens, scoped to the card.
   *
   * Decorative (aria-hidden): the ratios above carry the same information
   * as text.
   *
   * @param array<string, string> $tokens
   *   Scheme tokens.
   */
  private static function card(array $tokens): array {
    $map = [
      '--p-50' => 'oi-brand-50',
      '--p-100' => 'oi-brand-100',
      '--p-500' => 'oi-brand-500',
      '--p-600' => 'oi-brand-600',
      '--p-ink' => 'oi-brand-ink',
      '--p-ring' => 'oi-brand-ring',
      '--p-on' => 'oi-on-brand',
      '--p-page' => 'oi-page',
    ];
    $style = [];
    foreach ($map as $property => $token) {
      // #rrggbb values only reach the style attribute.
      $hex = ColorTokens::normalize($tokens[$token] ?? '');
      if ($hex !== NULL) {
        $style[] = $property . ':' . $hex;
      }
    }
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="oi-preview-card" style="{{ style }}" aria-hidden="true">
  <div class="oi-preview-card__row">
    <span class="oi-preview-card__button">{{ button }}</span>
    <span class="oi-preview-card__button oi-preview-card__button--hover">{{ hover }}</span>
    <span class="oi-preview-card__button oi-preview-card__button--focus">{{ focus }}</span>
  </div>
  <div class="oi-preview-card__surface">
    <span class="oi-preview-card__link">{{ link_white }}</span>
  </div>
  <div class="oi-preview-card__soft">
    <span class="oi-preview-card__link">{{ link_soft }}</span>
  </div>
  <div class="oi-preview-card__highlight">{{ highlight }} <span class="oi-preview-card__ink">{{ brand_text }}</span></div>
</div>',
      '#context' => [
        'style' => implode(';', $style),
        'button' => new TranslatableMarkup('Button'),
        'hover' => new TranslatableMarkup('Hover'),
        'focus' => new TranslatableMarkup('Focus'),
        'link_white' => new TranslatableMarkup('A link on white'),
        'link_soft' => new TranslatableMarkup('A link on the soft background'),
        'highlight' => new TranslatableMarkup('Highlight with'),
        'brand_text' => new TranslatableMarkup('brand text'),
      ],
    ];
  }

}
