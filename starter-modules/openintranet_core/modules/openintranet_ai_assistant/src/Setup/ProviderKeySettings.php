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
final class ProviderKeySettings implements ProviderKeySettingsInterface {

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function remember(string $provider_id, string $key_setting): string {
    $key_setting = '' !== $key_setting ? $key_setting : self::DEFAULT;
    $this->configFactory->getEditable(Assistant::SETTINGS)
      ->set(Assistant::PROVIDER_KEY_SETTINGS . '.' . $provider_id, $key_setting)
      ->save();

    return $key_setting;
  }

  /**
   * {@inheritdoc}
   */
  public function get(string $provider_id): string {
    return (string) ($this->config()->get(Assistant::PROVIDER_KEY_SETTINGS . '.' . $provider_id) ?? self::DEFAULT);
  }

  /**
   * {@inheritdoc}
   */
  public function config(): ImmutableConfig {
    return $this->configFactory->get(Assistant::SETTINGS);
  }

}
