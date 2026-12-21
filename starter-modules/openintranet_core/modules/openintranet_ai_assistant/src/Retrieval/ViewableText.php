<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Reads viewable entity text through field and entity access.
 */
final class ViewableText implements ViewableTextInterface {

  /**
   * Field types that hold readable text.
   */
  private const array TEXT_FIELD_TYPES = [
    'string',
    'string_long',
    'text',
    'text_long',
    'text_with_summary',
  ];

  /**
   * The prefix of the names of revision metadata fields.
   */
  private const string REVISION_FIELD_PREFIX = 'revision_';

  /**
   * {@inheritdoc}
   */
  public function field(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?FieldItemListInterface {
    if (FALSE === $entity->hasField($field_name)) {
      return NULL;
    }

    $items = $entity->get($field_name);

    if (
      TRUE === $items->isEmpty()
      || FALSE === $items->access(Assistant::VIEW_OPERATION, $account)
    ) {
      return NULL;
    }

    return $items;
  }

  /**
   * {@inheritdoc}
   */
  public function text(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?string {
    $items = $this->field($entity, $field_name, $account);

    if (NULL === $items) {
      return NULL;
    }

    $values = [];

    foreach ($items as $item) {
      $values[] = $this->plain((string) ($item->value ?? ''));
    }

    $text = trim(implode("\n", array_filter($values)));

    return '' === $text ? NULL : $text;
  }

  /**
   * {@inheritdoc}
   */
  public function texts(ContentEntityInterface $entity, AccountInterface $account): array {
    $texts = [];

    foreach ($entity->getFieldDefinitions() as $field_name => $definition) {
      if (
        TRUE === str_starts_with($field_name, self::REVISION_FIELD_PREFIX)
        || FALSE === in_array($definition->getType(), self::TEXT_FIELD_TYPES, TRUE)
      ) {
        continue;
      }

      $text = $this->text($entity, $field_name, $account);

      if (NULL !== $text) {
        $texts[$field_name] = $text;
      }
    }

    return $texts;
  }

  /**
   * {@inheritdoc}
   */
  public function labels(ContentEntityInterface $entity, string $field_name, AccountInterface $account): array {
    $items = $this->field($entity, $field_name, $account);

    if (FALSE === $items instanceof EntityReferenceFieldItemListInterface) {
      return [];
    }

    $labels = [];

    foreach ($items->referencedEntities() as $referenced) {
      if (TRUE === $referenced->access(Assistant::VIEW_OPERATION, $account)) {
        $labels[] = (string) $referenced->label();
      }
    }

    return $labels;
  }

  /**
   * Turns markup into single-spaced plain text.
   *
   * @param string $markup
   *   The markup, possibly with entities.
   *
   * @return string
   *   The text without tags, with whitespace collapsed.
   */
  private function plain(string $markup): string {
    $text = Html::decodeEntities(strip_tags(str_replace('<', ' <', $markup)));

    return trim((string) preg_replace(Text::WHITESPACE_PATTERN, ' ', $text));
  }

}
