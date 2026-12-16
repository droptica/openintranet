<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\openintranet_documents\Entity\OiDocument;
use Drupal\openintranet_documents\Entity\OiFolder;
use Drupal\openintranet_documents\OiFolderInterface;

/**
 * Service for managing folders.
 */
final class OiFolderManager implements OiFolderManagerInterface {

  /**
   * Constructs the folder manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ViewableEntityLoader $viewableEntityLoader,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getChildren(?OiFolderInterface $parent = NULL): array {
    $storage = $this->entityTypeManager->getStorage('oi_folder');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->sort('name');

    if ($parent === NULL) {
      $query->condition('parent', NULL, 'IS NULL');
    }
    else {
      $query->condition('parent', $parent->id());
    }

    return $this->viewableEntityLoader->load(OiFolder::class, $query->execute());
  }

  /**
   * {@inheritdoc}
   */
  public function getPath(OiFolderInterface $folder): array {
    $path = [$folder];
    $ancestors = $this->getAncestors($folder);
    return array_merge($ancestors, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function getAncestors(OiFolderInterface $folder): array {
    $ancestors = [];
    $parent = $folder->getParent();
    $maxDepth = 50;

    while ($parent !== NULL && $maxDepth-- > 0) {
      array_unshift($ancestors, $parent);
      $parent = $parent->getParent();
    }

    return $ancestors;
  }

  /**
   * {@inheritdoc}
   */
  public function hasChildren(OiFolderInterface $folder): bool {
    $storage = $this->entityTypeManager->getStorage('oi_folder');
    $count = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('parent', $folder->id())
      ->count()
      ->execute();

    return $count > 0;
  }

  /**
   * {@inheritdoc}
   */
  public function countDocuments(?OiFolderInterface $folder = NULL, bool $recursive = FALSE): int {
    $storage = $this->entityTypeManager->getStorage('oi_document');

    if (!$recursive) {
      $query = $storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('status', 1);

      if ($folder === NULL) {
        $query->notExists('folder');
      }
      else {
        $query->condition('folder', $folder->id());
      }

      return (int) $query->count()->execute();
    }

    // Recursive count - include all subfolders.
    $folderIds = $folder ? $this->getAllDescendantIds($folder) : [];
    if ($folder) {
      $folderIds[] = $folder->id();
    }

    if (empty($folderIds) && $folder !== NULL) {
      return 0;
    }

    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1);

    if ($folder === NULL) {
      // Count all documents.
    }
    else {
      $query->condition('folder', $folderIds, 'IN');
    }

    return (int) $query->count()->execute();
  }

  /**
   * Gets all descendant folder IDs.
   *
   * @param \Drupal\openintranet_documents\OiFolderInterface $folder
   *   The parent folder.
   *
   * @return int[]
   *   Array of descendant folder IDs.
   */
  private function getAllDescendantIds(OiFolderInterface $folder): array {
    $ids = [];
    $children = $this->getChildren($folder);

    foreach ($children as $child) {
      $ids[] = (int) $child->id();
      $ids = array_merge($ids, $this->getAllDescendantIds($child));
    }

    return $ids;
  }

  /**
   * {@inheritdoc}
   */
  public function getFolderStats(array $folders): array {
    if (empty($folders)) {
      return [];
    }

    $folderIds = array_map(fn($folder) => (int) $folder->id(), $folders);

    $subfolderIds = $this->entityTypeManager->getStorage('oi_folder')->getQuery()
      ->accessCheck(TRUE)
      ->condition('parent', $folderIds, 'IN')
      ->condition('status', 1)
      ->execute();
    $subfolderCounts = array_count_values(array_map(
      fn(OiFolder $subfolder): int => (int) $subfolder->getParentId(),
      $this->viewableEntityLoader->load(OiFolder::class, $subfolderIds),
    ));

    $documentIds = $this->entityTypeManager->getStorage('oi_document')->getQuery()
      ->accessCheck(TRUE)
      ->condition('folder', $folderIds, 'IN')
      ->condition('status', 1)
      ->execute();
    $documentCounts = array_count_values(array_map(
      fn(OiDocument $document): int => (int) $document->getFolderId(),
      $this->viewableEntityLoader->load(OiDocument::class, $documentIds),
    ));

    $stats = [];
    foreach ($folderIds as $folderId) {
      $stats[$folderId] = [
        'folders' => $subfolderCounts[$folderId] ?? 0,
        'documents' => $documentCounts[$folderId] ?? 0,
      ];
    }

    return $stats;
  }

  /**
   * {@inheritdoc}
   */
  public function search(string $query, int $limit = 20, int $offset = 0): array {
    $query = trim($query);
    if (empty($query)) {
      return ['results' => [], 'total' => 0];
    }

    $storage = $this->entityTypeManager->getStorage('oi_folder');

    $resultsQuery = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1);

    $orGroupResults = $resultsQuery->orConditionGroup()
      ->condition('name', '%' . $query . '%', 'LIKE')
      ->condition('description', '%' . $query . '%', 'LIKE');
    $resultsQuery->condition($orGroupResults);

    $ids = $resultsQuery
      ->sort('name')
      ->execute();
    $results = $this->viewableEntityLoader->load(OiFolder::class, $ids);

    return ['results' => array_slice($results, $offset, $limit, TRUE), 'total' => count($results)];
  }

}
