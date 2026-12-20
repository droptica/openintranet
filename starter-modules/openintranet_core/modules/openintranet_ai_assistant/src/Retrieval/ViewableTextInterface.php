<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Retrieval;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Reads entity text as plain text, only from fields the account may view.
 */
interface ViewableTextInterface {

  /**
   * Returns a field when it exists, is not empty and the account may view it.
   */
  public function field(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?FieldItemListInterface;

  /**
   * Returns the plain text of a text field, or NULL when it is not viewable.
   */
  public function text(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?string;

  /**
   * Returns the viewable text fields of an entity, keyed by field name.
   *
   * @return array<string, string>
   *   Plain text per field.
   */
  public function texts(ContentEntityInterface $entity, AccountInterface $account): array;

  /**
   * Returns the labels of referenced entities the account may view.
   *
   * @return string[]
   *   The labels.
   */
  public function labels(ContentEntityInterface $entity, string $field_name, AccountInterface $account): array;

}
