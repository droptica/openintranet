<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Describes any entity by its label and page.
 */
final class EntitySummaryBuilder extends SummaryBuilderBase {

  /**
   * {@inheritdoc}
   */
  public function applies(ContentEntityInterface $entity): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    return [
      'id' => (int) $entity->id(),
      'title' => (string) $entity->label(),
      'type' => (string) $entity->getEntityType()->getLabel(),
      'url' => $this->url($entity),
    ];
  }

}
