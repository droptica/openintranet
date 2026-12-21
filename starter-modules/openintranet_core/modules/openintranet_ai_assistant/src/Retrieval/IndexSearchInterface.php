<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Session\AccountInterface;

/**
 * Runs a Search API full-text query on behalf of an account.
 */
interface IndexSearchInterface {

  /**
   * Returns matching entities the account may view, best match first.
   *
   * @param string $index_id
   *   The Search API index.
   * @param string $keys
   *   The search words. Any of them may match.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account the query runs for.
   * @param int $range
   *   How many index rows to read.
   * @param array<int, array{0: string, 1: mixed, 2?: string}> $conditions
   *   Conditions as [field, value, operator].
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface[]
   *   The entities, one per entity ID.
   */
  public function search(string $index_id, string $keys, AccountInterface $account, int $range, array $conditions = []): array;

}
