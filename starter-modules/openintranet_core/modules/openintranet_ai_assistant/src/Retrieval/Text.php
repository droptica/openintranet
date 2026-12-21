<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Component\Utility\Unicode;

/**
 * Plain-text helpers for tool output.
 */
final class Text {

  /**
   * Shortest word worth matching.
   */
  private const int MIN_WORD_LENGTH = 3;

  /**
   * Shortest word matched when nothing longer is left, e.g. "HR" or "hr".
   */
  public const int MIN_SHORT_WORD_LENGTH = 2;

  /**
   * Matches a run of characters that are no letters or digits.
   */
  public const string NON_WORD_PATTERN = '/[^\p{L}\p{N}]+/u';

  /**
   * Matches a run of whitespace.
   */
  public const string WHITESPACE_PATTERN = '/\s+/u';

  /**
   * Matches a lowercase letter.
   */
  private const string LOWERCASE_PATTERN = '/\p{Ll}/u';

  /**
   * Matches a letter.
   */
  private const string LETTER_PATTERN = '/\p{L}/u';

  /**
   * Splits a query into the words worth matching.
   *
   * @param string $query
   *   The query.
   *
   * @return string[]
   *   Words of MIN_WORD_LENGTH or more, short ones without lower case such as
   *   "HR", or else the short words with a letter.
   */
  public static function words(string $query): array {
    $words = preg_split(self::NON_WORD_PATTERN, $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $worth_matching = array_filter($words, self::isWorthMatching(...));

    return array_values([] !== $worth_matching ? $worth_matching : array_filter($words, self::isShortWord(...)));
  }

  /**
   * Whether a word is long enough, or short but has no lower-case letters.
   *
   * @param string $word
   *   The word.
   *
   * @return bool
   *   TRUE when the word is worth matching.
   */
  private static function isWorthMatching(string $word): bool {
    return self::MIN_WORD_LENGTH <= mb_strlen($word)
      || (
        TRUE === self::isShortWord($word)
        && 0 === preg_match(self::LOWERCASE_PATTERN, $word)
      );
  }

  /**
   * Whether a word has a letter and MIN_SHORT_WORD_LENGTH or more characters.
   *
   * @param string $word
   *   The word.
   *
   * @return bool
   *   TRUE for a short word such as "hr".
   */
  private static function isShortWord(string $word): bool {
    return self::MIN_SHORT_WORD_LENGTH <= mb_strlen($word)
      && 1 === preg_match(self::LETTER_PATTERN, $word);
  }

  /**
   * Shortens text to a length on a word boundary.
   *
   * @param string $text
   *   The text.
   * @param int $length
   *   The maximum length, ellipsis included.
   *
   * @return string
   *   The text, shortened with an ellipsis when it was longer.
   */
  public static function truncate(string $text, int $length): string {
    return Unicode::truncate($text, $length, TRUE, TRUE);
  }

}
