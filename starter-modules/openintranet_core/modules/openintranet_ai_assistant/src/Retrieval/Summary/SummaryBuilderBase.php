<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval\Summary;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityMalformedException;
use Drupal\Core\Entity\Exception\UndefinedLinkTemplateException;
use Drupal\Core\Field\FieldItemListInterface;

/**
 * Shared helper of the summary builders.
 */
abstract class SummaryBuilderBase implements SummaryBuilderInterface {

  /**
   * The date format type that takes a PHP date format.
   */
  public const string DATE_FORMAT_TYPE = 'custom';

  /**
   * The PHP format of a day.
   */
  public const string DATE_FORMAT = 'Y-m-d';

  /**
   * Returns the site-relative URL of the entity page, if it has one.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   *
   * @return string|null
   *   The URL; NULL when the entity has no page.
   */
  protected function url(ContentEntityInterface $entity): ?string {
    try {
      return $entity->toUrl()->toString();
    }
    catch (EntityMalformedException | UndefinedLinkTemplateException) {
      return NULL;
    }
  }

  /**
   * Formats a timestamp field as a day.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface|null $items
   *   The timestamp field items; NULL when the field is not viewable.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter.
   *
   * @return string|null
   *   The date as Y-m-d; NULL when the field is not viewable.
   */
  protected function day(?FieldItemListInterface $items, DateFormatterInterface $date_formatter): ?string {
    if (NULL === $items) {
      return NULL;
    }

    return $date_formatter->format((int) $items->value, self::DATE_FORMAT_TYPE, self::DATE_FORMAT);
  }

}
