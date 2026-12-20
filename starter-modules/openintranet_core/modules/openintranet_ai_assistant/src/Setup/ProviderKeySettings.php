<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Remembers which provider setting holds the key ID.
 *
 * Saved at setup so rendering a page never calls the provider API.
 */
final class ProviderKeySettings {

  /**
   * The setting most providers use.
   */
  public const string DEFAULT = 'api_key';

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Stores the key setting of a provider and returns it.
   *
   * @param string $provider_id
   *   The provider plugin ID.
   * @param string $key_setting
   *   The setting name. Empty stores the default.
   */
  public function remember(string $provider_id, string $key_setting): string {
    $key_setting = '' !== $key_setting ? $key_setting : self::DEFAULT;
    $this->configFactory->getEditable(Assistant::SETTINGS)
      ->set('provider_key_settings.' . $provider_id, $key_setting)
      ->save();

    return $key_setting;
  }

  /**
   * Returns the key setting of a provider.
   */
  public function get(string $provider_id): string {
    return (string) ($this->config()->get('provider_key_settings.' . $provider_id) ?? self::DEFAULT);
  }

  /**
   * Returns the settings object, for its cacheability.
   */
  public function config(): ImmutableConfig {
    return $this->configFactory->get(Assistant::SETTINGS);
  }

}
