<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\openintranet_documents\Entity\OiFolder;
use Drupal\openintranet_documents\Service\ViewableEntityLoader;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a list controller for the OI Folder entity type.
 */
final class OiFolderListBuilder extends EntityListBuilder {

  /**
   * Constructs a new OiFolderListBuilder.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected readonly ViewableEntityLoader $viewableEntityLoader,
    protected readonly PagerManagerInterface $pagerManager,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): self {
    return new self(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('openintranet_documents.viewable_entity_loader'),
      $container->get('pager.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort($this->entityType->getKey(static::SORT_KEY));
    $ids = array_keys($this->viewableEntityLoader->load(OiFolder::class, $query->execute()));
    $page = $this->pagerManager->createPager(count($ids), $this->limit)->getCurrentPage();

    return array_slice($ids, $page * $this->limit, $this->limit);
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['#cache']['contexts'][] = 'user';

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['id'] = $this->t('ID');
    $header['name'] = $this->t('Name');
    $header['parent'] = $this->t('Parent');
    $header['status'] = $this->t('Status');
    $header['uid'] = $this->t('Author');
    $header['created'] = $this->t('Created');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\openintranet_documents\OiFolderInterface $entity */
    $row['id'] = $entity->id();
    $row['name'] = $entity->toLink();
    $row['parent'] = $entity->getParent()?->toLink() ?? '-';
    $row['status'] = $entity->isActive() ? $this->t('Active') : $this->t('Inactive');
    $row['uid']['data'] = $entity->get('uid')->view(['label' => 'hidden']);
    $row['created']['data'] = $entity->get('created')->view(['label' => 'hidden']);
    return $row + parent::buildRow($entity);
  }

}
