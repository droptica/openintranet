<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant_test\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;

/**
 * Field access for the assistant tests.
 */
final class FieldAccessHooks {

  /**
   * Fields only accounts with "view secret field" may view.
   */
  public const array SECRET_FIELDS = ['field_secret', 'field_phone'];

  /**
   * Implements hook_entity_field_access().
   *
   * @param string $operation
   *   The operation: view, edit or delete.
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field_definition
   *   The field definition.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account asking for access.
   * @param \Drupal\Core\Field\FieldItemListInterface|null $items
   *   The field values, or NULL when checking the definition.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Forbidden for secret fields without the permission, neutral otherwise.
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if (
      'view' !== $operation
      || FALSE === in_array($field_definition->getName(), self::SECRET_FIELDS, TRUE)
    ) {
      return AccessResult::neutral();
    }

    return AccessResult::forbiddenIf(FALSE === $account->hasPermission('view secret field'))->cachePerPermissions();
  }

}
