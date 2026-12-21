<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Menu;

use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\WordFormsInterface;

/**
 * Ranks menu links against the user's words.
 *
 * A word in the title outranks the same word in the URL, which outranks the
 * menu trail.
 */
final class PageMatcher implements PageMatcherInterface {

  /**
   * The weight of a word found in the title of a link.
   */
  private const int TITLE_WEIGHT = 3;

  /**
   * The weight of a word found in the path of a link.
   */
  private const int PATH_WEIGHT = 2;

  /**
   * The weight of a word found in the menu trail of a link.
   */
  private const int TRAIL_WEIGHT = 1;

  /**
   * Constructs the matcher.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\WordFormsInterface $wordForms
   *   The word comparer.
   */
  public function __construct(
    private readonly WordFormsInterface $wordForms,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function match(array $links, string $query, int $limit): array {
    $words = array_map($this->wordForms->normalize(...), Text::words($query));

    if ([] === $words) {
      return [];
    }

    $scored = [];

    foreach ($links as $index => $link) {
      $places = [
        self::TITLE_WEIGHT => $this->wordForms->tokens($link['title']),
        self::PATH_WEIGHT => $this->wordForms->tokens((string) parse_url($link['url'], PHP_URL_PATH)),
        self::TRAIL_WEIGHT => $this->wordForms->tokens($link['trail']),
      ];
      $matched = 0;
      $score = 0;

      foreach ($words as $word) {
        $best = $this->bestPlace($word, $places);

        if (0 < $best) {
          $matched++;
          $score += $best;
        }
      }

      if (0 < $matched) {
        $scored[] = [$matched, $score, $index, $link];
      }
    }

    usort($scored, static fn(array $a, array $b): int => [$b[0], $b[1], $a[2]] <=> [$a[0], $a[1], $b[2]]);

    return array_map(static fn(array $row): array => $row[3], array_slice($scored, 0, $limit));
  }

  /**
   * Returns the weight of the best place a word appears in, or 0.
   *
   * @param string $word
   *   The word.
   * @param array<int, string[]> $places
   *   Tokens keyed by weight, highest first.
   *
   * @return int
   *   The weight; 0 when the word is in none of the places.
   */
  private function bestPlace(string $word, array $places): int {
    foreach ($places as $weight => $tokens) {
      foreach ($tokens as $token) {
        if (TRUE === $this->wordForms->same($word, $token)) {
          return $weight;
        }
      }
    }

    return 0;
  }

}
