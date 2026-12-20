<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\Component\Transliteration\PhpTransliteration;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\openintranet_ai_assistant\Retrieval\MatchExcerpt;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;
use Drupal\openintranet_ai_assistant\Retrieval\WordForms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that a search hit counts only when a word form is in viewable text.
 */
#[CoversClass(MatchExcerpt::class)]
#[CoversClass(WordForms::class)]
#[Group('openintranet_ai_assistant')]
final class MatchExcerptTest extends UnitTestCase {

  /**
   * Tests MatchExcerpt::find().
   *
   * @param string[] $words
   *   The query words.
   * @param string|null $expected
   *   The excerpt, or NULL when the hit does not count.
   */
  #[DataProvider('providerFind')]
  public function testFind(array $words, ?string $expected): void {
    $viewableText = $this->createMock(ViewableTextInterface::class);
    $viewableText->method('texts')->willReturn(['field_name' => 'Payroll manager in Kraków']);
    $entity = $this->createMock(ContentEntityInterface::class);
    $entity->method('label')->willReturn('alice');
    $matcher = new MatchExcerpt($viewableText, new WordForms(new PhpTransliteration()));

    $this->assertSame($expected, $matcher->find($entity, $words, $this->createMock(AccountInterface::class)));
  }

  /**
   * Data for testFind().
   *
   * @return array<string, array{string[], string|null}>
   *   Words and expected excerpt.
   */
  public static function providerFind(): array {
    return [
      'same word' => [['manager'], 'Payroll manager in Kraków'],
      'plural of a viewable word' => [['managers'], 'Payroll manager in Kraków'],
      'without diacritics' => [['Krakow'], 'Payroll manager in Kraków'],
      'label' => [['alice'], 'alice'],
      'word not in viewable text' => [['accountant'], NULL],
      'short shared start only' => [['pay'], NULL],
    ];
  }

}
