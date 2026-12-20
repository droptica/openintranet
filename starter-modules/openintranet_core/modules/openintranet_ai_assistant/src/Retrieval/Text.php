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
  public const int MIN_WORD_LENGTH = 3;

  /**
   * Shortest word worth matching when it has no lower-case letters.
   */
  private const int MIN_UPPER_CASE_LENGTH = 2;

  /**
   * Splits a query into the words worth matching.
   *
   * @return string[]
   *   The words, including short ones without lower case, such as "HR".
   */
  public static function words(string $query): array {
    $words = preg_split('/[^\p{L}\p{N}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];

    return array_values(array_filter($words, self::isWorthMatching(...)));
  }

  /**
   * Whether a word is long enough, or short but has no lower-case letters.
   */
  private static function isWorthMatching(string $word): bool {
    return self::MIN_WORD_LENGTH <= mb_strlen($word)
      || (
        self::MIN_UPPER_CASE_LENGTH <= mb_strlen($word)
        && 1 === preg_match('/\p{L}/u', $word)
        && 0 === preg_match('/\p{Ll}/u', $word)
      );
  }

  /**
   * Shortens text to a length on a word boundary.
   */
  public static function truncate(string $text, int $length): string {
    return Unicode::truncate($text, $length, TRUE, TRUE);
  }

}
