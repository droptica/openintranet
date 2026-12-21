<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

/**
 * Compares words loosely enough that "managers" finds "manager".
 */
interface WordFormsInterface {

  /**
   * Returns a word in lower case without diacritics.
   *
   * @param string $word
   *   The word, or any text.
   *
   * @return string
   *   The normalized text.
   */
  public function normalize(string $word): string;

  /**
   * Splits text into normalized words.
   *
   * @param string $text
   *   The text.
   *
   * @return string[]
   *   The words.
   */
  public function tokens(string $text): array;

  /**
   * Whether two normalized words are equal or share a long enough beginning.
   *
   * @param string $word
   *   The normalized word searched for.
   * @param string $token
   *   The normalized word found in the text.
   *
   * @return bool
   *   TRUE when the two count as forms of one word.
   */
  public function same(string $word, string $token): bool;

}
