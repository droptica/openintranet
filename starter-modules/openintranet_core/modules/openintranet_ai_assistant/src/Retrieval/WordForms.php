<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Component\Transliteration\TransliterationInterface;

/**
 * Compares words loosely enough that "managers" finds "manager".
 */
final class WordForms {

  /**
   * Letters two words must share to count as forms of one word.
   */
  private const int MIN_SHARED_PREFIX = 4;

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly TransliterationInterface $transliteration,
  ) {}

  /**
   * Returns a word in lower case without diacritics.
   */
  public function normalize(string $word): string {
    return mb_strtolower($this->transliteration->transliterate($word));
  }

  /**
   * Splits text into normalized words.
   *
   * @return string[]
   *   The words.
   */
  public function tokens(string $text): array {
    return preg_split('/[^\p{L}\p{N}]+/u', $this->normalize($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
  }

  /**
   * Whether two normalized words are equal or share a long enough beginning.
   */
  public function same(string $word, string $token): bool {
    if ($word === $token) {
      return TRUE;
    }

    $length = min(mb_strlen($word), mb_strlen($token));

    if (self::MIN_SHARED_PREFIX > $length) {
      return FALSE;
    }

    $shared = 0;

    while (
      $shared < $length
      && mb_substr($word, $shared, 1) === mb_substr($token, $shared, 1)
    ) {
      $shared++;
    }

    return self::MIN_SHARED_PREFIX <= $shared
      && $length - 1 <= $shared;
  }

}
