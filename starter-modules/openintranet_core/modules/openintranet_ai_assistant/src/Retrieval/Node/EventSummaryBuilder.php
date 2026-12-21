<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Node;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderBase;
use Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderInterface;
use Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface;

/**
 * Describes an event: the node row plus when and where.
 */
final class EventSummaryBuilder extends SummaryBuilderBase {

  /**
   * The event content type.
   */
  public const string BUNDLE = 'event';

  /**
   * The event field with its date range.
   */
  public const string DATE_FIELD = 'field_event_date';

  /**
   * The date range property with the start.
   */
  private const string START_PROPERTY = 'start_date';

  /**
   * The date range property with the end.
   */
  private const string END_PROPERTY = 'end_date';

  /**
   * The event field that tells whether it takes place online.
   */
  private const string ONLINE_FIELD = 'field_event_online';

  /**
   * The event field that hides its location.
   */
  private const string HIDE_LOCATION_FIELD = 'field_hide_location';

  /**
   * The event field with its address.
   */
  private const string LOCATION_FIELD = 'field_event_location';

  /**
   * The address property with the organization.
   */
  private const string ORGANIZATION_PROPERTY = 'organization';

  /**
   * The address property with the street line.
   */
  private const string ADDRESS_LINE_PROPERTY = 'address_line1';

  /**
   * The address property with the city.
   */
  private const string LOCALITY_PROPERTY = 'locality';

  /**
   * The PHP format of a day and time.
   */
  private const string DATE_TIME_FORMAT = 'Y-m-d H:i';

  /**
   * Constructs the builder.
   *
   * @param \Drupal\openintranet_ai_assistant\Retrieval\ViewableTextInterface $viewableText
   *   The viewable text reader.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\openintranet_ai_assistant\Retrieval\Summary\SummaryBuilderInterface $nodeSummaryBuilder
   *   The builder of the node row.
   */
  public function __construct(
    private readonly ViewableTextInterface $viewableText,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly SummaryBuilderInterface $nodeSummaryBuilder,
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
    $date = $this->viewableText->field($entity, self::DATE_FIELD, $account)?->first();

    return $row + [
      'starts' => $this->dateTime($date?->get(self::START_PROPERTY)->getValue()),
      'ends' => $this->dateTime($date?->get(self::END_PROPERTY)->getValue()),
      'location' => $this->location($entity, $account),
      'online' => NULL === $this->viewableText->field($entity, self::ONLINE_FIELD, $account)
        ? NULL
        : (bool) $entity->get(self::ONLINE_FIELD)->value,
    ];
  }

  /**
   * Formats a date in the account's time zone.
   *
   * @param mixed $date
   *   The date field property value; anything but a date yields NULL.
   *
   * @return string|null
   *   The date and time as Y-m-d H:i; NULL when there is no date.
   */
  private function dateTime(mixed $date): ?string {
    if (FALSE === $date instanceof DrupalDateTime) {
      return NULL;
    }

    return $this->dateFormatter->format($date->getTimestamp(), self::DATE_FORMAT_TYPE, self::DATE_TIME_FORMAT);
  }

  /**
   * Returns the address, unless the editor chose to hide it.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The event.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return string|null
   *   The organization, street and city; NULL when hidden or not viewable.
   */
  private function location(ContentEntityInterface $entity, AccountInterface $account): ?string {
    if (
      TRUE === $entity->hasField(self::HIDE_LOCATION_FIELD)
      && TRUE === (bool) $entity->get(self::HIDE_LOCATION_FIELD)->value
    ) {
      return NULL;
    }

    $address = $this->viewableText->field($entity, self::LOCATION_FIELD, $account)?->first();

    if (NULL === $address) {
      return NULL;
    }

    $parts = array_filter([
      $address->get(self::ORGANIZATION_PROPERTY)->getValue(),
      $address->get(self::ADDRESS_LINE_PROPERTY)->getValue(),
      $address->get(self::LOCALITY_PROPERTY)->getValue(),
    ]);

    return [] === $parts ? NULL : implode(', ', $parts);
  }

}
