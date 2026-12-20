<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\user\RoleInterface;

/**
 * Gives roles the permissions the chat needs.
 */
final class AssistantRoles {

  /**
   * Permissions a role needs to chat with the assistant.
   */
  public const array PERMISSIONS = [
    Assistant::PERMISSION,
    'access deepchat api',
  ];

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Parses a comma-separated list of role IDs.
   *
   * @return string[]
   *   The role IDs.
   *
   * @throws \InvalidArgumentException
   *   When a role does not exist or is the anonymous role.
   */
  public function parse(string $roles): array {
    $role_ids = array_values(array_unique(array_filter(array_map('trim', explode(',', $roles)))));
    $existing = $this->entityTypeManager->getStorage('user_role')->loadMultiple($role_ids);

    if ([] === $role_ids) {
      throw new \InvalidArgumentException('Name at least one role.');
    }

    foreach ($role_ids as $role_id) {
      if (FALSE === isset($existing[$role_id])) {
        throw new \InvalidArgumentException(sprintf('The role "%s" does not exist.', $role_id));
      }

      if (RoleInterface::ANONYMOUS_ID === $role_id) {
        throw new \InvalidArgumentException('The assistant is not available to anonymous users.');
      }
    }

    return $role_ids;
  }

  /**
   * Grants the chat permissions to the roles.
   *
   * @param string[] $role_ids
   *   The role IDs.
   */
  public function grant(array $role_ids): void {
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultiple($role_ids) as $role) {
      assert($role instanceof RoleInterface);

      foreach (self::PERMISSIONS as $permission) {
        $role->grantPermission($permission);
      }

      $role->save();
    }
  }

  /**
   * Takes the chat permission from the roles.
   *
   * The Deep Chat API permission stays; other assistants may use it.
   *
   * @param string[] $role_ids
   *   The role IDs.
   */
  public function revoke(array $role_ids): void {
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultiple($role_ids) as $role) {
      assert($role instanceof RoleInterface);
      $role->revokePermission(Assistant::PERMISSION)->save();
    }
  }

}
