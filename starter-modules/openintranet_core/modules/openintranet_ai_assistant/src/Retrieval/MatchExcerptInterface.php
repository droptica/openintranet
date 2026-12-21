<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Confirms a search hit against what the account may read.
 */
interface MatchExcerptInterface {

  /**
   * Returns an excerpt around the first word found in a viewable text field.
   *
   * The search index may hold text the account cannot view.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string[] $words
   *   The words to look for.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   *
   * @return string|null
   *   The excerpt, or NULL when no word is in a viewable field.
   */
  public function find(ContentEntityInterface $entity, array $words, AccountInterface $account): ?string;

}
