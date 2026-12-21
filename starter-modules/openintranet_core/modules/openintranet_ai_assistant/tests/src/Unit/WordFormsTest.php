<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\Component\Transliteration\PhpTransliteration;
use Drupal\openintranet_ai_assistant\Retrieval\WordForms;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which word forms count as the same word.
 */
#[CoversClass(WordForms::class)]
#[Group('openintranet_ai_assistant')]
final class WordFormsTest extends UnitTestCase {

  /**
   * Tests WordForms::same().
   *
   * @param string $word
   *   The query word.
   * @param string $token
   *   The word in the text.
   * @param bool $expected
   *   Whether they count as the same word.
   */
  #[DataProvider('providerSame')]
  public function testSame(string $word, string $token, bool $expected): void {
    $this->assertSame($expected, (new WordForms(new PhpTransliteration()))->same($word, $token));
  }

  /**
   * Data for testSame().
   *
   * @return array<string, array{string, string, bool}>
   *   Word, token and the expected result.
   */
  public static function providerSame(): array {
    return [
      'same word' => ['fee', 'fee', TRUE],
      'short plural with s' => ['fee', 'fees', TRUE],
      'short plural with es' => ['tax', 'taxes', TRUE],
      'singular of a short plural' => ['taxes', 'tax', TRUE],
      'longer form' => ['manager', 'managers', TRUE],
      'short word inside another' => ['tax', 'taxi', FALSE],
      'short shared start only' => ['pay', 'payroll', FALSE],
    ];
  }

}
