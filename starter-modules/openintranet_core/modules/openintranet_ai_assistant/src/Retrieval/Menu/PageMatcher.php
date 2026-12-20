<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Menu;

use Drupal\openintranet_ai_assistant\Retrieval\Text;
use Drupal\openintranet_ai_assistant\Retrieval\WordForms;

/**
 * Ranks menu links against the user's words.
 *
 * A word in the title outranks the same word in the URL, which outranks the
 * menu trail.
 */
final class PageMatcher {

  /**
   * Constructs the matcher.
   */
  public function __construct(
    private readonly WordForms $wordForms,
  ) {}

  /**
   * Returns the best matching links, best first.
   *
   * @param list<array{title: string, trail: string, url: string}> $links
   *   The links.
   * @param string $query
   *   The user's words.
   * @param int $limit
   *   How many links to return.
   *
   * @return list<array{title: string, trail: string, url: string}>
   *   The matches.
   */
  public function match(array $links, string $query, int $limit): array {
    $words = array_map($this->wordForms->normalize(...), Text::words($query));

    if ([] === $words) {
      return [];
    }

    $scored = [];

    foreach ($links as $index => $link) {
      $places = [
        3 => $this->wordForms->tokens($link['title']),
        2 => $this->wordForms->tokens((string) parse_url($link['url'], PHP_URL_PATH)),
        1 => $this->wordForms->tokens($link['trail']),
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
