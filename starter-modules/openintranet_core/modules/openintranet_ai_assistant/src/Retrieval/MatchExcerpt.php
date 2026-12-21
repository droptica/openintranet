<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Finds search words in an entity's viewable text and cuts an excerpt.
 */
final class MatchExcerpt implements MatchExcerptInterface {

  /**
   * Longest excerpt, in characters.
   */
  private const int LENGTH = 240;

  /**
   * Characters kept before the match.
   */
  private const int LEAD = 80;

  /**
   * Matches a word.
   */
  private const string WORD_PATTERN = '/[\p{L}\p{N}]+/u';

  /**
   * Marks where an excerpt is cut.
   */
  private const string ELLIPSIS = '…';

  /**
   * Constructs the service.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface $viewableText
   *   The viewable text reader.
   * @param \Drupal\openintranet_ai_assistant\Retrieval\WordFormsInterface $wordForms
   *   The word comparer.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
    private readonly WordFormsInterface $wordForms,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function find(ContentEntityInterface $entity, array $words, AccountInterface $account): ?string {
    $texts = $this->viewableText->texts($entity, $account);
    $label = (string) $entity->label();

    if ('' !== $label) {
      $texts = ['label' => $label] + $texts;
    }

    $words = array_map($this->wordForms->normalize(...), $words);

    foreach ($texts as $text) {
      $position = $this->position($text, $words);

      if (NULL !== $position) {
        return $this->excerpt($text, $position);
      }
    }

    return NULL;
  }

  /**
   * Returns the character position of the first word form found in the text.
   *
   * @param string $text
   *   The text.
   * @param string[] $words
   *   Normalized words.
   *
   * @return int|null
   *   The position in characters; NULL when no word form is in the text.
   */
  private function position(string $text, array $words): ?int {
    preg_match_all(self::WORD_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);

    foreach ($matches[0] as [$token, $offset]) {
      $token = $this->wordForms->normalize($token);

      foreach ($words as $word) {
        if (TRUE === $this->wordForms->same($word, $token)) {
          return mb_strlen(substr($text, 0, $offset));
        }
      }
    }

    return NULL;
  }

  /**
   * Cuts the text around a position.
   *
   * @param string $text
   *   The text.
   * @param int $position
   *   The character position of the match.
   *
   * @return string
   *   The whole text when short, else a slice marked with ellipses.
   */
  private function excerpt(string $text, int $position): string {
    if (self::LENGTH >= mb_strlen($text)) {
      return $text;
    }

    $start = max(0, $position - self::LEAD);
    $excerpt = mb_substr($text, $start, self::LENGTH);

    return (0 < $start ? self::ELLIPSIS : '') . $excerpt . self::ELLIPSIS;
  }

}
