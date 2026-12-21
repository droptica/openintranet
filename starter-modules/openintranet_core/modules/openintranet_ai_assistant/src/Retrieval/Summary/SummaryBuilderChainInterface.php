<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Picks the summary builder for an entity.
 */
interface SummaryBuilderChainInterface {

  /**
   * Builds the row for an entity.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return array<string, scalar|list<string>>
   *   The row, without empty values.
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array;

}
