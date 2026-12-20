<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\tool\Tool\Node;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists events in a date range.
 */
#[Tool(
  id: 'openintranet_ai_assistant:list_events',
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
   * The time service.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->time = $container->get('datetime.time');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function bundle(): string {
    return 'event';
  }

  /**
   * {@inheritdoc}
   */
  protected function alterQuery(QueryInterface $query, array $values): void {
    $from = $this->day((string) ($values['from'] ?? ''))
      ?? DrupalDateTime::createFromTimestamp($this->time->getRequestTime());
    $from->setTime(0, 0);
    $query->condition('field_event_date.end_value', $this->storageValue($from), '>=');
    $to = $this->day((string) ($values['to'] ?? ''));

    if (NULL !== $to) {
      $to->setTime(23, 59, 59);
      $query->condition('field_event_date.value', $this->storageValue($to), '<=');
    }

    $query->sort('field_event_date.value');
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
   */
  private function day(string $value): ?DrupalDateTime {
    if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
      return NULL;
    }

    try {
      $day = DrupalDateTime::createFromFormat('Y-m-d', $value);
    }
    catch (\Exception) {
      return NULL;
    }

    return $value === $day->format('Y-m-d') ? $day : NULL;
  }

  /**
   * Formats a date the way daterange fields store it, in UTC.
   */
  private function storageValue(DrupalDateTime $date): string {
    $utc = clone $date;
    $utc->setTimezone(new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE));

    return $utc->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

}
