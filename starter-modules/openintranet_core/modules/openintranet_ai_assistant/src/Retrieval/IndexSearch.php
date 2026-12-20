<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\search_api\IndexInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs a Search API full-text query on behalf of an account.
 */
final class IndexSearch implements IndexSearchInterface {

  /**
   * Constructs the search.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function search(string $index_id, string $keys, AccountInterface $account, int $range, array $conditions = []): array {
    $index = $this->index($index_id);

    if (NULL === $index) {
      return [];
    }

    $query = $index->query()->range(0, $range);
    $query->setOption('search_api_access_account', $account);

    if ('' !== trim($keys)) {
      $query->getParseMode()->setConjunction('OR');
      $query->keys($keys);
    }

    foreach ($conditions as $condition) {
      $query->addCondition($condition[0], $condition[1], $condition[2] ?? '=');
    }

    $entities = [];

    foreach ($query->execute()->getResultItems() as $item) {
      $entity = $item->getOriginalObject()?->getValue();

      if (
        FALSE === $entity instanceof ContentEntityInterface
        || TRUE === isset($entities[$entity->getEntityTypeId() . ':' . $entity->id()])
        || FALSE === $entity->access('view', $account)
      ) {
        continue;
      }

      $entities[$entity->getEntityTypeId() . ':' . $entity->id()] = $entity;
    }

    return array_values($entities);
  }

  /**
   * Loads an enabled index.
   */
  private function index(string $index_id): ?IndexInterface {
    $index = $this->entityTypeManager->getStorage('search_api_index')->load($index_id);

    if (
      $index instanceof IndexInterface
      && TRUE === $index->status()
    ) {
      return $index;
    }

    $this->logger->warning('The search index @index is missing or disabled, so the assistant cannot search it.', ['@index' => $index_id]);

    return NULL;
  }

}
