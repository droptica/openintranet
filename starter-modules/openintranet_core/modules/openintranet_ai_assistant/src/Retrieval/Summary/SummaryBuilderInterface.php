<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Builds the row the assistant's tools return for one entity.
 *
 * Tag a service "openintranet_ai_assistant.summary_builder"; the
 * highest-priority applicable builder wins.
 */
interface SummaryBuilderInterface {

  /**
   * Whether this builder describes the entity.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   *
   * @return bool
   *   TRUE when this builder can build the entity's row.
   */
  public function applies(ContentEntityInterface $entity): bool;

  /**
   * Builds the row.
   *
   * Every row has "id" and "title", and "url" (a path starting with /) when
   * the entity has a page.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return array<string, scalar|list<string>>
   *   The values. Empty values are left out.
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array;

}
