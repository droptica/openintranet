<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Retrieval\Node\EventSummaryBuilder;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists events in a date range.
 */
#[Tool(
  id: self::ID,
  label: new TranslatableMarkup('List events'),
  description: new TranslatableMarkup('Lists intranet events that end on or after a date, soonest first, with start, end, location and url. Without dates it lists upcoming events.'),
  operation: ToolOperation::Read,
  permission: Assistant::PERMISSION,
  input_definitions: [
    'from' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('From'),
      description: new TranslatableMarkup('First day, YYYY-MM-DD. Defaults to today.'),
      required: FALSE,
    ),
    'to' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('To'),
      description: new TranslatableMarkup('Last day, YYYY-MM-DD. Optional.'),
      required: FALSE,
    ),
    'limit' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Limit'),
      description: new TranslatableMarkup('Number of events, @default by default, at most @max.', [
        '@default' => self::DEFAULT_LIMIT,
        '@max' => self::MAX_LIMIT,
      ]),
      required: FALSE,
    ),
  ],
)]
final class ListEvents extends NodeListToolBase {

  /**
   * The plugin ID of the tool.
   */
  private const string ID = 'openintranet_ai_assistant:list_events';

  /**
   * The ID of the time service.
   */
  private const string TIME_SERVICE = 'datetime.time';

  /**
   * The column with the start of an event.
   */
  private const string START_COLUMN = EventSummaryBuilder::DATE_FIELD . '.value';

  /**
   * The column with the end of an event.
   */
  private const string END_COLUMN = EventSummaryBuilder::DATE_FIELD . '.end_value';

  /**
   * The query operator for a value that is not smaller.
   */
  private const string AT_LEAST = '>=';

  /**
   * The query operator for a value that is not larger.
   */
  private const string AT_MOST = '<=';

  /**
   * The hour of the last second of a day.
   */
  private const int LAST_HOUR = 23;

  /**
   * The minute of the last second of a day.
   */
  private const int LAST_MINUTE = 59;

  /**
   * The second of the last second of a day.
   */
  private const int LAST_SECOND = 59;

  /**
   * Matches a day as the model passes it.
   */
  private const string DAY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

  /**
   * The time service.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->time = $container->get(self::TIME_SERVICE);

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function bundle(): string {
    return EventSummaryBuilder::BUNDLE;
  }

  /**
   * {@inheritdoc}
   */
  protected function alterQuery(QueryInterface $query, array $values): void {
    $from = $this->day((string) ($values['from'] ?? ''))
      ?? DrupalDateTime::createFromTimestamp($this->time->getRequestTime());
    $from->setTime(0, 0);
    $query->condition(self::END_COLUMN, $this->storageValue($from), self::AT_LEAST);
    $to = $this->day((string) ($values['to'] ?? ''));

    if (NULL !== $to) {
      $to->setTime(self::LAST_HOUR, self::LAST_MINUTE, self::LAST_SECOND);
      $query->condition(self::START_COLUMN, $this->storageValue($to), self::AT_MOST);
    }

    $query->sort(self::START_COLUMN);
  }

  /**
   * {@inheritdoc}
   */
  protected function emptyMessage(array $values): TranslatableMarkup {
    return new TranslatableMarkup('There are no events in this period.');
  }

  /**
   * {@inheritdoc}
   */
  protected function validate(array $values): ?TranslatableMarkup {
    foreach (['from', 'to'] as $name) {
      $value = (string) ($values[$name] ?? '');

      if (
        '' !== $value
        && NULL === $this->day($value)
      ) {
        return new TranslatableMarkup('"@value" is not a date. Pass @name as YYYY-MM-DD.', [
          '@value' => $value,
          '@name' => $name,
        ]);
      }
    }

    return NULL;
  }

  /**
   * Parses a real YYYY-MM-DD day in the user's time zone.
   *
   * @param string $value
   *   The date as typed.
   *
   * @return \Drupal\Core\Datetime\DrupalDateTime|null
   *   The start of the day, or NULL when the value is not a real date.
   */
  private function day(string $value): ?DrupalDateTime {
    if (1 !== preg_match(self::DAY_PATTERN, $value)) {
      return NULL;
    }

    try {
      $day = DrupalDateTime::createFromFormat(EventSummaryBuilder::DATE_FORMAT, $value);
    }
    catch (\Exception) {
      return NULL;
    }

    return $value === $day->format(EventSummaryBuilder::DATE_FORMAT) ? $day : NULL;
  }

  /**
   * Formats a date the way daterange fields store it, in UTC.
   *
   * @param \Drupal\Core\Datetime\DrupalDateTime $date
   *   The date to format.
   *
   * @return string
   *   The UTC date-time string.
   */
  private function storageValue(DrupalDateTime $date): string {
    $utc = clone $date;
    $utc->setTimezone(new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE));

    return $utc->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

}
