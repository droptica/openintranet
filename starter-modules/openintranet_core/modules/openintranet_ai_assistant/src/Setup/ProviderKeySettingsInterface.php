<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Config\ImmutableConfig;

/**
 * Remembers which provider setting holds the key ID.
 */
interface ProviderKeySettingsInterface {

  /**
   * The setting most providers use.
   */
  public const string DEFAULT = 'api_key';

  /**
   * Stores the key setting of a provider and returns it.
   *
   * @param string $provider_id
   *   The provider plugin ID.
   * @param string $key_setting
   *   The setting name. Empty stores the default.
   *
   * @return string
   *   The stored setting name.
   */
  public function remember(string $provider_id, string $key_setting): string;

  /**
   * Returns the key setting of a provider.
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return string
   *   The setting name; the default when none is stored.
   */
  public function get(string $provider_id): string;

  /**
   * Returns the settings object, for its cacheability.
   *
   * @return \Drupal\Core\Config\ImmutableConfig
   *   The module settings.
   */
  public function config(): ImmutableConfig;

}
