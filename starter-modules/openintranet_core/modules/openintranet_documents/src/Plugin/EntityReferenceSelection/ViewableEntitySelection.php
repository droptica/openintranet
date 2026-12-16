<?php

declare(strict_types=1);

namespace Drupal\openintranet_documents\Plugin\EntityReferenceSelection;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Plugin\EntityReferenceSelection\DefaultSelection;
use Drupal\openintranet_documents\Service\ViewableEntityLoader;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Selection handler for viewable entities.
 */
abstract class ViewableEntitySelection extends DefaultSelection {

  /**
   * The viewable entity loader.
   */
  protected ViewableEntityLoader $viewableEntityLoader;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->viewableEntityLoader = $container->get('openintranet_documents.viewable_entity_loader');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getReferenceableEntities($match = NULL, $match_operator = 'CONTAINS', $limit = 0) {
    $entities = $this->viewableEntityLoader->load($this->entityClass(), $this->buildEntityQuery($match, $match_operator)->execute());
    if ($limit > 0) {
      $entities = array_slice($entities, 0, $limit, TRUE);
    }

    $options = [];
    foreach ($entities as $id => $entity) {
      $options[$entity->bundle()][$id] = Html::escape($this->entityRepository->getTranslationFromContext($entity)->label() ?? '');
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function validateReferenceableEntities(array $ids) {
    return array_keys($this->viewableEntityLoader->load($this->entityClass(), parent::validateReferenceableEntities($ids)));
  }

  /**
   * Returns the entity class.
   *
   * @return class-string<\Drupal\Core\Entity\EntityInterface>
   *   The entity class.
   */
  private function entityClass(): string {
    return $this->entityTypeManager->getDefinition($this->configuration['target_type'])->getClass();
  }

}
