<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderChainInterface;
use Drupal\openintranet_ai_assistant\Retrieval\ToolOutputInterface;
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
   * How many candidates to fetch per result wanted, as some are filtered out.
   */
  protected const int CANDIDATE_FACTOR = 2;

  /**
   * Longest text input a tool searches for, in characters.
   */
  protected const int MAX_INPUT_LENGTH = 200;

  /**
   * The entity type ID of content.
   */
  protected const string NODE_ENTITY_TYPE = 'node';

  /**
   * The ID of the entity type manager service.
   */
  protected const string ENTITY_TYPE_MANAGER_SERVICE = 'entity_type.manager';

  /**
   * The ID of the entity repository service.
   */
  protected const string ENTITY_REPOSITORY_SERVICE = 'entity.repository';

  /**
   * The tool output builder.
   */
  protected ToolOutputInterface $output;

  /**
   * The summary builders.
   */
  protected SummaryBuilderChainInterface $summaries;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->output = $container->get(ToolOutputInterface::class);
    $instance->summaries = $container->get(SummaryBuilderChainInterface::class);

    return $instance;
  }

  /**
   * Returns the requested number of rows, within bounds.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   *
   * @return int
   *   The number of rows, at least 1.
   */
  protected function limit(array $values): int {
    $limit = (int) ($values['limit'] ?? 0);

    return 0 < $limit ? min($limit, static::MAX_LIMIT) : static::DEFAULT_LIMIT;
  }

  /**
   * Returns a text input, trimmed and cut to the longest allowed length.
   *
   * @param array<string, mixed> $values
   *   The tool input values.
   * @param string $name
   *   The input name.
   *
   * @return string
   *   The text; empty when the input is missing.
   */
  protected function text(array $values, string $name): string {
    return mb_substr(trim((string) ($values[$name] ?? '')), 0, self::MAX_INPUT_LENGTH);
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
        || FALSE === $entity->access(Assistant::VIEW_OPERATION, $this->currentUser)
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
