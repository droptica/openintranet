<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\openintranet_ai_assistant\Retrieval\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which words of a query are worth matching.
 */
#[CoversClass(Text::class)]
#[Group('openintranet_ai_assistant')]
final class TextTest extends UnitTestCase {

  /**
   * Tests Text::words().
   *
   * @param string $query
   *   The query.
   * @param string[] $expected
   *   The words kept.
   */
  #[DataProvider('providerWords')]
  public function testWords(string $query, array $expected): void {
    $this->assertSame($expected, Text::words($query));
  }

  /**
   * Data for testWords().
   *
   * @return array<string, array{string, string[]}>
   *   Query and expected words.
   */
  public static function providerWords(): array {
    return [
      'long words' => ['parking rules', ['parking', 'rules']],
      'acronym with a word' => ['IT policy', ['IT', 'policy']],
      'acronym alone' => ['HR', ['HR']],
      'short lower-case word alone' => ['hr', ['hr']],
      'short lower-case word with a long one' => ['hr policy', ['policy']],
      'single letters' => ['a b', []],
      'caseless script' => ['休暇', ['休暇']],
      'short number' => ['10 x', []],
    ];
  }

}
