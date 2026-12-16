<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\EntityTypeRepositoryInterface;

/**
 * Loads entities the current user may view.
 */
final class ViewableEntityLoader {

  /**
   * Constructs the loader.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeRepositoryInterface $entityTypeRepository,
  ) {}

  /**
   * Loads the viewable entities among the given IDs.
   *
   * @param class-string<T> $entityClass
   *   The entity class.
   * @param array<int|string> $ids
   *   The entity IDs.
   *
   * @return array<int|string, T>
   *   The viewable entities, keyed by ID, in the order of $ids.
   *
   * @template T of \Drupal\Core\Entity\EntityInterface
   */
  public function load(string $entityClass, array $ids): array {
    $storage = $this->entityTypeManager->getStorage($this->entityTypeRepository->getEntityTypeFromClass($entityClass));
    $viewable = [];
    foreach ($storage->loadMultiple($ids) as $id => $entity) {
      if ($entity instanceof $entityClass && $entity->access('view')) {
        $viewable[$id] = $entity;
      }
    }

    return $viewable;
  }

}
