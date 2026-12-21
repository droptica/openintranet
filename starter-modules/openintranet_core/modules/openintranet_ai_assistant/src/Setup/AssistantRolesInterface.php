<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

/**
 * Gives roles the permissions the chat needs.
 */
interface AssistantRolesInterface {

  /**
   * Parses a comma-separated list of role IDs.
   *
   * @param string $roles
   *   Comma-separated role IDs.
   *
   * @return string[]
   *   The role IDs.
   *
   * @throws \InvalidArgumentException
   *   When a role does not exist or is the anonymous role.
   */
  public function parse(string $roles): array;

  /**
   * Grants the chat permissions to the roles.
   *
   * @param string[] $role_ids
   *   The role IDs.
   */
  public function grant(array $role_ids): void;

  /**
   * Takes the chat permissions from the roles.
   *
   * The Deep Chat API permission stays on a role that another enabled
   * assistant serves; an assistant without roles serves every role.
   *
   * @param string[] $role_ids
   *   The role IDs.
   */
  public function revoke(array $role_ids): void;

}
