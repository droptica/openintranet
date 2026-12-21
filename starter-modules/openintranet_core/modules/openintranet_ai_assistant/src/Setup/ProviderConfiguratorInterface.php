<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

/**
 * Connects an AI provider to its key and picks the chat model.
 */
interface ProviderConfiguratorInterface {

  /**
   * Sets the provider up and returns the model the assistant should use.
   *
   * @param string $provider_id
   *   The provider plugin ID.
   * @param string $model_id
   *   The model, or an empty string for the provider's tool-calling default.
   * @param string $api_key_env
   *   The variable that holds the key. Empty uses a keyless setup when one
   *   applies, otherwise the default variable name.
   * @param string $key_setting
   *   The provider setting that holds the key ID. Empty uses the one the
   *   provider declares.
   *
   * @return string
   *   The model ID.
   *
   * @throws \InvalidArgumentException
   *   When the provider is not installed or no model can be determined.
   */
  public function configure(string $provider_id, string $model_id, string $api_key_env, string $key_setting = ''): string;

}
