<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Node;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;

/**
 * Describes an event: the node row plus when and where.
 */
final class EventSummaryBuilder extends SummaryBuilderBase {

  /**
   * The event content type.
   */
  private const string BUNDLE = 'event';

  /**
   * Constructs the builder.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly NodeSummaryBuilder $nodeSummaryBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(ContentEntityInterface $entity): bool {
    return $entity instanceof NodeInterface
      && self::BUNDLE === $entity->bundle();
  }

  /**
   * {@inheritdoc}
   */
  public function build(ContentEntityInterface $entity, AccountInterface $account): array {
    $row = $this->nodeSummaryBuilder->build($entity, $account);
    unset($row['published']);
    $date = $this->viewableText->field($entity, 'field_event_date', $account)?->first();

    return $row + [
      'starts' => $this->dateTime($date?->get('start_date')->getValue()),
      'ends' => $this->dateTime($date?->get('end_date')->getValue()),
      'location' => $this->location($entity, $account),
      'online' => NULL === $this->viewableText->field($entity, 'field_event_online', $account)
        ? NULL
        : (bool) $entity->get('field_event_online')->value,
    ];
  }

  /**
   * Formats a date in the account's time zone.
   */
  private function dateTime(mixed $date): ?string {
    if (FALSE === $date instanceof DrupalDateTime) {
      return NULL;
    }

    return $this->dateFormatter->format($date->getTimestamp(), 'custom', 'Y-m-d H:i');
  }

  /**
   * Returns the address, unless the editor chose to hide it.
   */
  private function location(ContentEntityInterface $entity, AccountInterface $account): ?string {
    if (
      TRUE === $entity->hasField('field_hide_location')
      && TRUE === (bool) $entity->get('field_hide_location')->value
    ) {
      return NULL;
    }

    $address = $this->viewableText->field($entity, 'field_event_location', $account)?->first();

    if (NULL === $address) {
      return NULL;
    }

    $parts = array_filter([
      $address->get('organization')->getValue(),
      $address->get('address_line1')->getValue(),
      $address->get('locality')->getValue(),
    ]);

    return [] === $parts ? NULL : implode(', ', $parts);
  }

}
