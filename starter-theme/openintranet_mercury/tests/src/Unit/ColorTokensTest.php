<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_mercury\Unit;

use Drupal\openintranet_mercury\ColorScheme\ColorTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the custom colour scheme token generator.
 */
#[CoversClass(ColorTokens::class)]
#[Group('openintranet_mercury')]
final class ColorTokensTest extends TestCase {

  /**
   * Every generated pair meets WCAG 2.2 AA, whatever the input colour.
   */
  #[DataProvider('colors')]
  public function testContrast(string $hex): void {
    $result = ColorTokens::fromHex($hex);
    $tokens = $result['tokens'];
    foreach ($tokens as $value) {
      $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $value);
    }
    $this->assertContains($tokens['oi-on-brand'], [ColorTokens::WHITE, ColorTokens::DARK]);

    $text_pairs = [
      'primary-foreground on primary',
      'primary-foreground on primary-hover',
      'ink on card',
      'ink on background',
      'ink on secondary',
      'ink on accent',
      'foreground on accent',
      'muted-foreground on background',
    ];
    foreach ($text_pairs as $pair) {
      $this->assertGreaterThanOrEqual(ColorTokens::TEXT_RATIO, $result['ratios'][$pair], "$hex: $pair");
    }
    foreach (['ring on card', 'ring on background', 'ring on secondary', 'input on background'] as $pair) {
      $this->assertGreaterThanOrEqual(ColorTokens::UI_RATIO, $result['ratios'][$pair], "$hex: $pair");
    }
    // The reported ratios are computed from the returned hex values.
    $this->assertSame(round(ColorTokens::contrast($tokens['oi-on-brand'], $tokens['oi-brand-500']), 2), $result['ratios']['primary-foreground on primary']);
  }

  /**
   * Input colours: light, medium, dark, greys, extremes, built-in brands.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function colors(): array {
    $cases = [];
    $colors = [
      '#ffe600', '#e4572e', '#1b4332', '#3d50fd', '#0f766e', '#6d28d9',
      '#475569', '#808080', '#777777', '#ffffff', '#000000', '#00ff00',
      '#ff00ff', '#00ffff', '#0000ff', '#ff0000', '#f59e0b', '#0ea5e9',
    ];
    foreach ($colors as $hex) {
      $cases[$hex] = [$hex];
    }
    return $cases;
  }

  /**
   * A colour that already works stays as it is; the others are reported.
   */
  public function testAdjustments(): void {
    // Dark green: white text 11.08:1, nothing to change.
    $dark = ColorTokens::fromHex('#1B4332');
    $this->assertSame('#1b4332', $dark['tokens']['oi-brand-500']);
    $this->assertSame(ColorTokens::WHITE, $dark['tokens']['oi-on-brand']);
    $this->assertSame([], $dark['adjustments']);

    // Yellow: dark text, darker ink, the ring uses the ink.
    $yellow = ColorTokens::fromHex('#FFE600');
    $this->assertSame('#ffe600', $yellow['tokens']['oi-brand-500']);
    $this->assertSame(ColorTokens::DARK, $yellow['tokens']['oi-on-brand']);
    $this->assertSame($yellow['tokens']['oi-brand-ink'], $yellow['tokens']['oi-brand-ring']);
    $this->assertSame(['ink', 'ring'], array_column($yellow['adjustments'], 'token'));

    // Mid grey: neither white nor dark text reaches 4.5:1, so primary moves.
    $grey = ColorTokens::fromHex('#808080');
    $this->assertNotSame('#808080', $grey['tokens']['oi-brand-500']);
    $this->assertSame('primary', $grey['adjustments'][0]['token']);
    $this->assertGreaterThanOrEqual(ColorTokens::TEXT_RATIO, $grey['adjustments'][0]['ratio']);
  }

  /**
   * Only #rrggbb input is accepted; the CSS prints validated values only.
   */
  public function testInputAndCss(): void {
    $this->assertSame('#0f766e', ColorTokens::normalize(' #0F766E '));
    $this->assertSame('#0f766e', ColorTokens::normalize('0f766e'));
    $this->assertNull(ColorTokens::normalize('#fff'));
    $this->assertNull(ColorTokens::normalize('red'));
    $this->assertNull(ColorTokens::normalize('#0f766e;}body{'));

    $css = ColorTokens::css([
      'oi-brand-500' => '#0f766e',
      'oi-page' => 'red;}</style><script>',
      'evil' => '#000000',
    ]);
    $this->assertSame(':root[data-color-scheme="custom"]{--oi-brand-500:#0f766e}', $css);
    $this->assertSame('', ColorTokens::css(['oi-page' => '#ffffff'], '"]{}'));

    $this->expectException(\InvalidArgumentException::class);
    ColorTokens::fromHex('not a colour');
  }

  /**
   * The built-in schemes pass every pair and match src/theme.css.
   */
  public function testPresets(): void {
    $css = (string) file_get_contents(dirname(__DIR__, 3) . '/src/theme.css');
    foreach (ColorTokens::PRESETS as $id => $tokens) {
      $result = ColorTokens::preset($id);
      $this->assertNotNull($result);
      foreach ($result['ratios'] as $pair => $ratio) {
        $minimum = str_starts_with($pair, 'ring ') || $pair === 'input on background' ? ColorTokens::UI_RATIO : ColorTokens::TEXT_RATIO;
        $this->assertGreaterThanOrEqual($minimum, $ratio, "$id: $pair");
      }

      // The scheme block in theme.css: the :root primitives for the
      // default, a :root[data-color-scheme] block for the others.
      $selector = $id === 'openintranet' ? ':root {' : ':root[data-color-scheme="' . $id . '"] {';
      $start = strpos($css, $selector);
      $this->assertNotFalse($start, "$id: block in theme.css");
      $block = substr($css, $start, strpos($css, '}', $start) - $start);
      foreach (['oi-brand-50', 'oi-brand-100', 'oi-brand-500', 'oi-brand-600', 'oi-page'] as $name) {
        $this->assertMatchesRegularExpression('/--' . $name . ':\s*' . preg_quote($tokens[$name], '/') . ';/', $block, "$id: --$name");
      }
      // Built-in light schemes keep the default roles (ink 600, ring 500).
      $this->assertSame($tokens['oi-brand-600'], $tokens['oi-brand-ink']);
      $this->assertSame($tokens['oi-brand-500'], $tokens['oi-brand-ring']);
    }
    $this->assertNull(ColorTokens::preset('custom'));
  }

  /**
   * WCAG reference values.
   */
  public function testContrastReference(): void {
    $this->assertEqualsWithDelta(21.0, ColorTokens::contrast('#000000', '#ffffff'), 0.001);
    $this->assertEqualsWithDelta(5.58, ColorTokens::contrast('#3d50fd', '#ffffff'), 0.005);
    $this->assertEqualsWithDelta(1.0, ColorTokens::contrast('#777777', '#777777'), 0.001);
  }

}
