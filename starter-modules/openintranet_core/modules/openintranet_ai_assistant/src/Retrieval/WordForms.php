<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Component\Transliteration\TransliterationInterface;

/**
 * Compares words loosely enough that "managers" finds "manager".
 */
final class WordForms implements WordFormsInterface {

  /**
   * Letters two words must share to count as forms of one word.
   */
  private const int MIN_SHARED_PREFIX = 4;

  /**
   * The usual ending of a plural.
   */
  private const string PLURAL_SUFFIX = 's';

  /**
   * The ending of a plural after a sibilant.
   */
  private const string LONG_PLURAL_SUFFIX = 'es';

  /**
   * Constructs the service.
   *
   * @param \Drupal\Component\Transliteration\TransliterationInterface $transliteration
   *   The transliteration service.
   */
  public function __construct(
    private readonly TransliterationInterface $transliteration,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function normalize(string $word): string {
    return mb_strtolower($this->transliteration->transliterate($word));
  }

  /**
   * {@inheritdoc}
   */
  public function tokens(string $text): array {
    return preg_split(Text::NON_WORD_PATTERN, $this->normalize($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
  }

  /**
   * {@inheritdoc}
   */
  public function same(string $word, string $token): bool {
    if (
      $word === $token
      || TRUE === $this->isPlural($word, $token)
      || TRUE === $this->isPlural($token, $word)
    ) {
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

  /**
   * Whether a word is another plus a plural ending, as in "tax" and "taxes".
   *
   * @param string $singular
   *   The shorter word.
   * @param string $plural
   *   The longer word.
   *
   * @return bool
   *   TRUE when the longer word is the shorter one plus "s" or "es".
   */
  private function isPlural(string $singular, string $plural): bool {
    return in_array($plural, [$singular . self::PLURAL_SUFFIX, $singular . self::LONG_PLURAL_SUFFIX], TRUE);
  }

}
