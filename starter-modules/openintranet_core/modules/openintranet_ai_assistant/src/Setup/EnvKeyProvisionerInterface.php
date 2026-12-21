<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\key\KeyInterface;

/**
 * Keeps a key entity that reads its value from an environment variable.
 */
interface EnvKeyProvisionerInterface {

  /**
   * The entity type ID of keys.
   */
  public const string KEY_ENTITY_TYPE = 'key';

  /**
   * The key property that names where its value comes from.
   */
  public const string KEY_PROVIDER_PROPERTY = 'key_provider';

  /**
   * Creates the key, or points an existing one at the variable.
   *
   * @param string $key_id
   *   The key entity ID.
   * @param string $label
   *   The key label.
   * @param string $api_key_env
   *   The environment variable that holds the key value.
   *
   * @return \Drupal\key\KeyInterface
   *   The saved key; a key with another provider is returned untouched.
   */
  public function ensure(string $key_id, string $label, string $api_key_env): KeyInterface;

}
