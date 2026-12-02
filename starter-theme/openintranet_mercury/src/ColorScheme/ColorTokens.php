<?php

declare(strict_types=1);

namespace Drupal\openintranet_mercury\ColorScheme;

/**
 * Derives the scheme tokens of a custom colour scheme from one brand colour.
 *
 * Plain PHP (no Drupal dependency), so it can be unit tested. The tokens are
 * the tier-1 primitives a colour scheme overrides in src/theme.css
 * (`:root[data-color-scheme="<id>"]`): the brand ramp, the colour of text on
 * the brand, the text/link "ink", the focus ring and the page tint. Tier-2
 * tokens read them, so every component follows.
 *
 * Shades are computed in OKLCH (perceptual lightness); contrast is the WCAG
 * 2.2 ratio of the relative luminance of the final #rrggbb values, so the
 * numbers match what a contrast checker measures in the browser:
 * - text on the brand (white or dark navy) >= 4.5:1 on primary and hover;
 *   when neither colour reaches it, primary is darkened or lightened to the
 *   nearest lightness that does;
 * - ink (links, text on soft brand surfaces) >= 4.5:1 on card, background,
 *   secondary and accent;
 * - ring (focus ring, selected-state borders) >= 3:1 on card, background and
 *   secondary.
 */
final class ColorTokens {

  /**
   * White (--oi-white): card surface and light text on the brand.
   */
  public const WHITE = '#ffffff';

  /**
   * Dark navy (--oi-navy-900): body text and dark text on a light brand.
   */
  public const DARK = '#0e1930';

  /**
   * Neutral text tokens that sit on the generated page tint.
   */
  public const MUTED_FOREGROUND = '#4b5466';
  public const INPUT = '#737c8f';

  public const TEXT_RATIO = 4.5;
  public const UI_RATIO = 3.0;

  /**
   * Tokens of the built-in schemes, as in src/theme.css.
   *
   * The CSS applies them; this copy feeds the settings form preview (swatches,
   * ratios). ColorTokensTest compares both, so they cannot drift apart.
   */
  public const PRESETS = [
    'openintranet' => [
      'oi-brand-50' => '#eff1fc',
      'oi-brand-100' => '#dee1fc',
      'oi-brand-500' => '#3d50fd',
      'oi-brand-600' => '#313eb8',
      'oi-brand-ink' => '#313eb8',
      'oi-brand-ring' => '#3d50fd',
      'oi-on-brand' => self::WHITE,
      'oi-page' => '#f0f3fa',
    ],
    'teal' => [
      'oi-brand-50' => '#effaf8',
      'oi-brand-100' => '#cff0ea',
      'oi-brand-500' => '#0f766e',
      'oi-brand-600' => '#115e59',
      'oi-brand-ink' => '#115e59',
      'oi-brand-ring' => '#0f766e',
      'oi-on-brand' => self::WHITE,
      'oi-page' => '#eef5f4',
    ],
    'violet' => [
      'oi-brand-50' => '#f5f3ff',
      'oi-brand-100' => '#e9e3fd',
      'oi-brand-500' => '#6d28d9',
      'oi-brand-600' => '#5b21b6',
      'oi-brand-ink' => '#5b21b6',
      'oi-brand-ring' => '#6d28d9',
      'oi-on-brand' => self::WHITE,
      'oi-page' => '#f4f2fa',
    ],
    'graphite' => [
      'oi-brand-50' => '#f1f5f9',
      'oi-brand-100' => '#e2e8f0',
      'oi-brand-500' => '#475569',
      'oi-brand-600' => '#334155',
      'oi-brand-ink' => '#334155',
      'oi-brand-ring' => '#475569',
      'oi-on-brand' => self::WHITE,
      'oi-page' => '#f1f3f6',
    ],
  ];

  /**
   * Lightness / chroma of the light surfaces (calibrated on the default blue).
   */
  private const PAGE = [0.964, 0.10, 0.010];
  private const SOFT = [0.960, 0.20, 0.016];
  private const ACCENT = [0.915, 0.45, 0.040];

  /**
   * Hover shade: lightness step and chroma factor.
   */
  private const HOVER_STEP = 0.09;
  private const HOVER_CHROMA = 0.85;

  /**
   * Lightness step of the contrast searches.
   */
  private const SEARCH_STEP = 0.005;

  /**
   * Returns the colour as lowercase #rrggbb, or NULL if it is not one.
   *
   * Accepts "#rrggbb" and "rrggbb" (any case); nothing else.
   */
  public static function normalize(string $value): ?string {
    $value = strtolower(trim($value));
    if (preg_match('/^#?([0-9a-f]{6})$/', $value, $matches) !== 1) {
      return NULL;
    }
    return '#' . $matches[1];
  }

  /**
   * Computes the scheme tokens for a brand colour.
   *
   * @param string $hex
   *   The brand colour, #rrggbb.
   *
   * @return array{tokens: array<string, string>, ratios: array<string, float>, adjustments: list<array{token: string, from: string, to: string, ratio: float, reason: string}>}
   *   - tokens: custom property name (without "--") => #rrggbb;
   *   - ratios: pair label => contrast ratio (2 decimals) of the result;
   *   - adjustments: what was changed to reach AA (empty when nothing was).
   *
   * @throws \InvalidArgumentException
   *   When $hex is not a #rrggbb colour.
   */
  public static function fromHex(string $hex): array {
    $base = self::normalize($hex);
    if ($base === NULL) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a #rrggbb colour.', $hex));
    }
    [$l, $c, $h] = self::hexToOklch($base);
    $adjustments = [];

    // Primary and the text on it: white, else dark, else move the lightness.
    $primary = $base;
    if (self::contrast($base, self::WHITE) >= self::TEXT_RATIO) {
      $on_brand = self::WHITE;
    }
    elseif (self::contrast($base, self::DARK) >= self::TEXT_RATIO) {
      $on_brand = self::DARK;
    }
    else {
      $darker = self::searchLightness($l, $c, $h, -1, static fn (string $x): bool => self::contrast($x, self::WHITE) >= self::TEXT_RATIO);
      $lighter = self::searchLightness($l, $c, $h, 1, static fn (string $x): bool => self::contrast($x, self::DARK) >= self::TEXT_RATIO);
      if ($lighter === NULL || ($darker !== NULL && abs($darker[1] - $l) <= abs($lighter[1] - $l))) {
        [$primary, $l] = $darker ?? [self::DARK, 0.0];
        $on_brand = self::WHITE;
        $reason = 'darkened';
      }
      else {
        [$primary, $l] = $lighter;
        $on_brand = self::DARK;
        $reason = 'lightened';
      }
      $adjustments[] = [
        'token' => 'primary',
        'from' => $base,
        'to' => $primary,
        'ratio' => round(self::contrast($primary, $on_brand), 2),
        'reason' => $reason,
      ];
    }

    // Hover / footer bottom: one step darker; lighter if dark text on the
    // darker shade would fall below 4.5:1.
    $hover = self::oklchToHex($l - self::HOVER_STEP, $c * self::HOVER_CHROMA, $h);
    if (self::contrast($hover, $on_brand) < self::TEXT_RATIO) {
      $hover = self::oklchToHex($l + self::HOVER_STEP, $c * self::HOVER_CHROMA, $h);
    }
    if (self::contrast($hover, $on_brand) < self::TEXT_RATIO) {
      $hover = $primary;
    }

    // Light surfaces in the brand hue.
    $page = self::oklchToHex(self::PAGE[0], min(self::PAGE[2], $c * self::PAGE[1]), $h);
    $soft = self::oklchToHex(self::SOFT[0], min(self::SOFT[2], $c * self::SOFT[1]), $h);
    $accent = self::oklchToHex(self::ACCENT[0], min(self::ACCENT[2], $c * self::ACCENT[1]), $h);
    $light_surfaces = [self::WHITE, $page, $soft, $accent];

    // Ink: the hover shade (as the built-in schemes) or primary, whichever is
    // darker, else darker still until it reads on every light surface.
    $ink_passes = static function (string $x) use ($light_surfaces): bool {
      foreach ($light_surfaces as $surface) {
        if (self::contrast($x, $surface) < self::TEXT_RATIO) {
          return FALSE;
        }
      }
      return TRUE;
    };
    $ink = self::hexToOklch($hover)[0] < $l ? $hover : $primary;
    if (!$ink_passes($ink)) {
      [$start_l, $start_c] = self::hexToOklch($ink);
      $found = self::searchLightness($start_l, $start_c, $h, -1, $ink_passes);
      $from = $ink;
      $ink = $found[0] ?? self::DARK;
      $adjustments[] = [
        'token' => 'ink',
        'from' => $from,
        'to' => $ink,
        'ratio' => round(min(array_map(static fn (string $s): float => self::contrast($ink, $s), $light_surfaces)), 2),
        'reason' => 'darkened',
      ];
    }

    // Ring and selected-state borders: primary when it is a visible UI
    // colour on the light surfaces, the ink otherwise.
    $ring = $primary;
    foreach ([self::WHITE, $page, $soft] as $surface) {
      if (self::contrast($primary, $surface) < self::UI_RATIO) {
        $ring = $ink;
        $adjustments[] = [
          'token' => 'ring',
          'from' => $primary,
          'to' => $ink,
          'ratio' => round(min(self::contrast($ink, self::WHITE), self::contrast($ink, $page), self::contrast($ink, $soft)), 2),
          'reason' => 'ink',
        ];
        break;
      }
    }

    $tokens = [
      'oi-brand-50' => $soft,
      'oi-brand-100' => $accent,
      'oi-brand-500' => $primary,
      'oi-brand-600' => $hover,
      'oi-brand-ink' => $ink,
      'oi-brand-ring' => $ring,
      'oi-on-brand' => $on_brand,
      'oi-page' => $page,
    ];
    return [
      'tokens' => $tokens,
      'ratios' => self::ratios($tokens),
      'adjustments' => $adjustments,
    ];
  }

  /**
   * Returns a built-in scheme in the shape of fromHex(), or NULL.
   *
   * @return array{tokens: array<string, string>, ratios: array<string, float>, adjustments: list<array{token: string, from: string, to: string, ratio: float, reason: string}>}|null
   *   The preset's tokens and ratios; presets need no adjustments.
   */
  public static function preset(string $id): ?array {
    $tokens = self::PRESETS[$id] ?? NULL;
    if ($tokens === NULL) {
      return NULL;
    }
    return [
      'tokens' => $tokens,
      'ratios' => self::ratios($tokens),
      'adjustments' => [],
    ];
  }

  /**
   * Contrast ratios of the pairs the tokens are used in.
   *
   * @param array<string, string> $tokens
   *   Tokens as returned by fromHex().
   *
   * @return array<string, float>
   *   Pair label => ratio, rounded to 2 decimals.
   */
  public static function ratios(array $tokens): array {
    $pairs = [
      'primary-foreground on primary' => ['oi-on-brand', 'oi-brand-500'],
      'primary-foreground on primary-hover' => ['oi-on-brand', 'oi-brand-600'],
      'ink on card' => ['oi-brand-ink', self::WHITE],
      'ink on background' => ['oi-brand-ink', 'oi-page'],
      'ink on secondary' => ['oi-brand-ink', 'oi-brand-50'],
      'ink on accent' => ['oi-brand-ink', 'oi-brand-100'],
      'ring on card' => ['oi-brand-ring', self::WHITE],
      'ring on background' => ['oi-brand-ring', 'oi-page'],
      'ring on secondary' => ['oi-brand-ring', 'oi-brand-50'],
      'foreground on accent' => [self::DARK, 'oi-brand-100'],
      'muted-foreground on background' => [self::MUTED_FOREGROUND, 'oi-page'],
      'input on background' => [self::INPUT, 'oi-page'],
    ];
    $ratios = [];
    foreach ($pairs as $label => [$a, $b]) {
      $ratios[$label] = round(self::contrast($tokens[$a] ?? $a, $tokens[$b] ?? $b), 2);
    }
    return $ratios;
  }

  /**
   * Returns the CSS rule that applies the tokens to a scheme.
   *
   * Only values produced by fromHex() (#rrggbb) are printed: anything else
   * is dropped, so user input never reaches the stylesheet.
   *
   * @param array<string, string> $tokens
   *   Tokens as returned by fromHex().
   * @param string $scheme
   *   The data-color-scheme value, [a-z0-9-] only.
   */
  public static function css(array $tokens, string $scheme = 'custom'): string {
    if (preg_match('/^[a-z0-9-]+$/', $scheme) !== 1) {
      return '';
    }
    $declarations = [];
    foreach ($tokens as $name => $value) {
      if (preg_match('/^oi-[a-z0-9-]+$/', $name) === 1 && preg_match('/^#[0-9a-f]{6}$/', $value) === 1) {
        $declarations[] = '--' . $name . ':' . $value;
      }
    }
    return ':root[data-color-scheme="' . $scheme . '"]{' . implode(';', $declarations) . '}';
  }

  /**
   * WCAG 2.2 contrast ratio of two #rrggbb colours.
   */
  public static function contrast(string $a, string $b): float {
    $la = self::luminance($a);
    $lb = self::luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
  }

  /**
   * WCAG relative luminance of a #rrggbb colour.
   */
  public static function luminance(string $hex): float {
    [$r, $g, $b] = array_map(self::toLinear(...), self::hexToRgb($hex));
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
  }

  /**
   * Converts #rrggbb to OKLCH.
   *
   * @return array{float, float, float}
   *   Lightness (0-1), chroma, hue (degrees).
   */
  public static function hexToOklch(string $hex): array {
    [$r, $g, $b] = array_map(self::toLinear(...), self::hexToRgb($hex));
    $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
    $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
    $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;
    $l = self::cbrt($l);
    $m = self::cbrt($m);
    $s = self::cbrt($s);
    $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
    $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
    $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
    $hue = rad2deg(atan2($bb, $a));
    return [$lightness, hypot($a, $bb), $hue < 0 ? $hue + 360 : $hue];
  }

  /**
   * Converts OKLCH to #rrggbb, reducing chroma until the colour is in sRGB.
   */
  public static function oklchToHex(float $lightness, float $chroma, float $hue): string {
    $lightness = max(0.0, min(1.0, $lightness));
    $rgb = self::oklchToLinearRgb($lightness, $chroma, $hue);
    if (!self::inGamut($rgb)) {
      $low = 0.0;
      $high = $chroma;
      for ($i = 0; $i < 24; $i++) {
        $mid = ($low + $high) / 2;
        if (self::inGamut(self::oklchToLinearRgb($lightness, $mid, $hue))) {
          $low = $mid;
        }
        else {
          $high = $mid;
        }
      }
      $rgb = self::oklchToLinearRgb($lightness, $low, $hue);
    }
    $hex = '#';
    foreach ($rgb as $channel) {
      $channel = max(0.0, min(1.0, $channel));
      $encoded = $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * ($channel ** (1 / 2.4)) - 0.055;
      $hex .= sprintf('%02x', (int) round(max(0.0, min(1.0, $encoded)) * 255));
    }
    return $hex;
  }

  /**
   * Walks the lightness from $lightness in $direction until $passes is met.
   *
   * @param float $lightness
   *   Start lightness (0-1); the start itself is not tested.
   * @param float $chroma
   *   Chroma (reduced per step to stay in sRGB).
   * @param float $hue
   *   Hue in degrees.
   * @param int $direction
   *   Direction: -1 darker, 1 lighter.
   * @param callable(string): bool $passes
   *   Test on the #rrggbb candidate.
   *
   * @return array{string, float}|null
   *   The first passing colour and its lightness, or NULL.
   */
  private static function searchLightness(float $lightness, float $chroma, float $hue, int $direction, callable $passes): ?array {
    for ($l = $lightness + $direction * self::SEARCH_STEP; $l >= 0.0 && $l <= 1.0; $l += $direction * self::SEARCH_STEP) {
      $candidate = self::oklchToHex($l, $chroma, $hue);
      if ($passes($candidate)) {
        return [$candidate, $l];
      }
    }
    return NULL;
  }

  /**
   * OKLCH to linear sRGB (may be out of gamut).
   *
   * @return array{float, float, float}
   *   Linear red, green, blue.
   */
  private static function oklchToLinearRgb(float $lightness, float $chroma, float $hue): array {
    $a = $chroma * cos(deg2rad($hue));
    $b = $chroma * sin(deg2rad($hue));
    $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
    return [
      4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
      -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
      -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
  }

  /**
   * Whether linear RGB channels are inside sRGB (with a rounding margin).
   *
   * @param array{float, float, float} $rgb
   *   Linear red, green, blue.
   */
  private static function inGamut(array $rgb): bool {
    foreach ($rgb as $channel) {
      if ($channel < -0.0001 || $channel > 1.0001) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Parses #rrggbb into 0-1 channels.
   *
   * @return array{float, float, float}
   *   Red, green, blue (gamma encoded).
   */
  private static function hexToRgb(string $hex): array {
    $hex = ltrim($hex, '#');
    return [
      hexdec(substr($hex, 0, 2)) / 255,
      hexdec(substr($hex, 2, 2)) / 255,
      hexdec(substr($hex, 4, 2)) / 255,
    ];
  }

  /**
   * Gamma-encoded sRGB channel to linear light.
   */
  private static function toLinear(float $channel): float {
    return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
  }

  /**
   * Real cube root (negative values stay negative).
   */
  private static function cbrt(float $value): float {
    return $value < 0 ? -((-$value) ** (1 / 3)) : $value ** (1 / 3);
  }

}
