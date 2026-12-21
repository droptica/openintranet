<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Menu;

/**
 * Ranks menu links against the user's words.
 */
interface PageMatcherInterface {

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
  public function match(array $links, string $query, int $limit): array;

}
