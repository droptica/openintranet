<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\user\RoleInterface;

/**
 * Gives roles the permissions the chat needs.
 */
final class AssistantRoles implements AssistantRolesInterface {

  /**
   * Permissions a role needs to chat with the assistant.
   */
  private const array PERMISSIONS = [
    Assistant::PERMISSION,
    self::DEEPCHAT_PERMISSION,
  ];

  /**
   * The AI Chatbot permission every DeepChat assistant needs.
   */
  private const string DEEPCHAT_PERMISSION = 'access deepchat api';

  /**
   * The entity type ID of roles.
   */
  private const string ROLE_ENTITY_TYPE = 'user_role';

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function parse(string $roles): array {
    $role_ids = array_values(array_unique(array_filter(array_map('trim', explode(',', $roles)))));
    $existing = $this->entityTypeManager->getStorage(self::ROLE_ENTITY_TYPE)->loadMultiple($role_ids);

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
   * {@inheritdoc}
   */
  public function grant(array $role_ids): void {
    foreach ($this->entityTypeManager->getStorage(self::ROLE_ENTITY_TYPE)->loadMultiple($role_ids) as $role) {
      assert($role instanceof RoleInterface);

      foreach (self::PERMISSIONS as $permission) {
        $role->grantPermission($permission);
      }

      $role->save();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function revoke(array $role_ids): void {
    $served = $this->rolesServedByOtherAssistants();

    foreach ($this->entityTypeManager->getStorage(self::ROLE_ENTITY_TYPE)->loadMultiple($role_ids) as $role) {
      assert($role instanceof RoleInterface);
      $role->revokePermission(Assistant::PERMISSION);

      if (
        NULL !== $served
        && FALSE === in_array($role->id(), $served, TRUE)
      ) {
        $role->revokePermission(self::DEEPCHAT_PERMISSION);
      }

      $role->save();
    }
  }

  /**
   * Returns the roles the other enabled assistants are limited to.
   *
   * @return string[]|null
   *   The role IDs, or NULL when one of them serves every role.
   */
  private function rolesServedByOtherAssistants(): ?array {
    $served = [];

    foreach ($this->entityTypeManager->getStorage(Assistant::ENTITY_TYPE)->loadMultiple() as $assistant) {
      assert($assistant instanceof ConfigEntityInterface);

      if (
        Assistant::ID === $assistant->id()
        || FALSE === $assistant->status()
      ) {
        continue;
      }

      $roles = array_keys(array_filter($assistant->get(Assistant::ROLES_PROPERTY) ?? []));

      if ([] === $roles) {
        return NULL;
      }

      $served = array_merge($served, $roles);
    }

    return $served;
  }

}
