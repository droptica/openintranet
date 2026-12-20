<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Drupal\openintranet_ai_assistant\Plugin\tool\Tool\AssistantToolBase;
use Drupal\tool\ExecutableResult;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists published nodes of one content type.
 */
abstract class NodeListToolBase extends AssistantToolBase {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The entity repository.
   */
  protected EntityRepositoryInterface $entityRepository;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->entityRepository = $container->get('entity.repository');

    return $instance;
  }

  /**
   * The content type to list.
   */
  abstract protected function bundle(): string;

  /**
   * Adds the tool's filters and sort to the query.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The node query, already limited to published nodes of the bundle.
   * @param array<string, mixed> $values
   *   The tool input values.
   */
  abstract protected function alterQuery(QueryInterface $query, array $values): void;

  /**
   * The message when nothing is listed.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   */
  abstract protected function emptyMessage(array $values): TranslatableMarkup;

  /**
   * Returns why the input cannot be used, or NULL when it can.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   */
  protected function validate(array $values): ?TranslatableMarkup {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $error = $this->validate($values);

    if (NULL !== $error) {
      return ExecutableResult::failure($error);
    }

    $limit = $this->limit($values);
    $storage = $this->entityTypeManager->getStorage('node');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $this->bundle())
      ->condition('status', NodeInterface::PUBLISHED)
      ->range(0, $limit * 2);
    $this->alterQuery($query, $values);
    $nodes = array_map(
      $this->entityRepository->getTranslationFromContext(...),
      $storage->loadMultiple($query->execute()),
    );

    return $this->output->rows($this->rows($nodes, $limit), $this->emptyMessage($values));
  }

}
