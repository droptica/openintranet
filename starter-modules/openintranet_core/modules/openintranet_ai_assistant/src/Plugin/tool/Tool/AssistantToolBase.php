<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderChain;
use Drupal\openintranet_ai_assistant\Retrieval\ToolOutput;
use Drupal\tool\Tool\ToolBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base of the assistant's read-only tools.
 *
 * Build rows with rows(), which drops entities the current user may not view.
 */
abstract class AssistantToolBase extends ToolBase implements ContainerFactoryPluginInterface {

  /**
   * Rows returned when the model does not ask for a number.
   */
  protected const int DEFAULT_LIMIT = 10;

  /**
   * Most rows one call may return.
   */
  protected const int MAX_LIMIT = 25;

  /**
   * The tool output builder.
   */
  protected ToolOutput $output;

  /**
   * The summary builders.
   */
  protected SummaryBuilderChain $summaries;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->output = $container->get(ToolOutput::class);
    $instance->summaries = $container->get(SummaryBuilderChain::class);

    return $instance;
  }

  /**
   * Returns the requested number of rows, within bounds.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   */
  protected function limit(array $values): int {
    $limit = (int) ($values['limit'] ?? 0);

    return 0 < $limit ? min($limit, static::MAX_LIMIT) : static::DEFAULT_LIMIT;
  }

  /**
   * Builds the rows of the entities the current user may view.
   *
   * @param iterable<mixed> $entities
   *   Candidate entities, best first. Anything else is skipped.
   * @param int $limit
   *   Most rows to return.
   * @param callable|null $extra
   *   Receives each viewable entity and returns values to add to its row (a
   *   NULL value removes that key), or NULL to skip the entity.
   *
   * @return list<array<string, mixed>>
   *   The rows.
   */
  protected function rows(iterable $entities, int $limit, ?callable $extra = NULL): array {
    $rows = [];

    foreach ($entities as $entity) {
      if (
        FALSE === $entity instanceof ContentEntityInterface
        || FALSE === $entity->access('view', $this->currentUser)
      ) {
        continue;
      }

      $values = NULL === $extra ? [] : $extra($entity);

      if (NULL === $values) {
        continue;
      }

      $row = array_merge($this->summaries->build($entity, $this->currentUser), $values);
      $rows[] = array_filter($row, static fn(mixed $value): bool => NULL !== $value);

      if ($limit <= count($rows)) {
        break;
      }
    }

    return $rows;
  }

}
