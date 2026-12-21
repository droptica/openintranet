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
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $field_name
   *   The field machine name.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return \Drupal\Core\Field\FieldItemListInterface|null
   *   The field items, or NULL when the field is missing, empty or hidden.
   */
  public function field(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?FieldItemListInterface;

  /**
   * Returns the plain text of a text field, or NULL when it is not viewable.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $field_name
   *   The field machine name.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return string|null
   *   The text; NULL when the field is not viewable or has no text.
   */
  public function text(ContentEntityInterface $entity, string $field_name, AccountInterface $account): ?string;

  /**
   * Returns the viewable text fields of an entity, keyed by field name.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return array<string, string>
   *   Plain text per field.
   */
  public function texts(ContentEntityInterface $entity, AccountInterface $account): array;

  /**
   * Returns the labels of referenced entities the account may view.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity.
   * @param string $field_name
   *   The entity reference field machine name.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account whose view access applies.
   *
   * @return string[]
   *   The labels.
   */
  public function labels(ContentEntityInterface $entity, string $field_name, AccountInterface $account): array;

}
