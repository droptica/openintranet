<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Picks the summary builder for an entity.
 */
final class SummaryBuilderChain {

  /**
   * Constructs the chain.
   *
   * @param iterable<\Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderInterface> $builders
   *   The builders, highest priority first.
   */
  public function __construct(
    private readonly iterable $builders,
  ) {}

  /**
   * Builds the row for an entity.
   *
   * @return array<string, scalar|list<string>>
   *   The row, without empty values.
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    foreach ($this->builders as $builder) {
      assert($builder instanceof SummaryBuilderInterface);

      if (TRUE === $builder->applies($entity)) {
        return array_filter(
          $builder->build($entity, $account),
          static fn(mixed $value): bool => NULL !== $value && '' !== $value && [] !== $value,
        );
      }
    }

    throw new \LogicException(sprintf('No summary builder applies to %s %s.', $entity->getEntityTypeId(), $entity->id()));
  }

}
