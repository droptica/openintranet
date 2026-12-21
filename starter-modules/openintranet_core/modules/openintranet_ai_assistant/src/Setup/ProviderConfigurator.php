<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\ai\AiProviderPluginManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Psr\Log\LoggerInterface;

/**
 * Connects an AI provider to its key and picks the chat model.
 */
final class ProviderConfigurator implements ProviderConfiguratorInterface {

  /**
   * Operation types the assistant needs, in the order a default is looked up.
   */
  private const array OPERATION_TYPES = [self::CHAT_WITH_TOOLS_OPERATION, Assistant::CHAT_OPERATION];

  /**
   * The AI operation type of a chat that calls tools.
   */
  private const string CHAT_WITH_TOOLS_OPERATION = 'chat_with_tools';

  /**
   * The prefix of the ID of the key of a provider.
   */
  private const string KEY_ID_PREFIX = 'openintranet_ai_';

  /**
   * The suffix of the default environment variable of a provider.
   */
  private const string ENV_VARIABLE_SUFFIX = '_API_KEY';

  /**
   * The setup data entry with the setting that holds the key.
   */
  private const string KEY_CONFIG_NAME = 'key_config_name';

  /**
   * The setup data entry with the default models.
   */
  private const string DEFAULT_MODELS = 'default_models';

  /**
   * The key of an AI provider definition with its label.
   */
  private const string LABEL = 'label';

  /**
   * Constructs the configurator.
   *
   * @param \Drupal\ai\AiProviderPluginManager $providerManager
   *   The AI provider manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\openintranet_ai_assistant\Setup\EnvKeyProvisionerInterface $keys
   *   Creates or updates the key entity.
   * @param \Drupal\openintranet_ai_assistant\Setup\ProviderKeySettingsInterface $keySettings
   *   Where each provider keeps its key.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger.
   * @param iterable<\Drupal\openintranet_ai_assistant\Setup\KeylessSetupInterface> $keylessSetups
   *   Setups for providers configured without a key variable.
   */
  public function __construct(
    private readonly AiProviderPluginManager $providerManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EnvKeyProvisionerInterface $keys,
    private readonly ProviderKeySettingsInterface $keySettings,
    private readonly LoggerInterface $logger,
    private readonly iterable $keylessSetups,
  ) {}

  /**
   * Returns the key ID this module uses for a provider.
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return string
   *   The key entity ID.
   */
  private function keyId(string $provider_id): string {
    return self::KEY_ID_PREFIX . $provider_id;
  }

  /**
   * Returns the variable read when none is given, e.g. "OPENAI_API_KEY".
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return string
   *   The variable name.
   */
  private function defaultEnvVariable(string $provider_id): string {
    return strtoupper($provider_id) . self::ENV_VARIABLE_SUFFIX;
  }

  /**
   * {@inheritdoc}
   */
  public function configure(string $provider_id, string $model_id, string $api_key_env, string $key_setting = ''): string {
    $definition = $this->providerManager->getDefinition($provider_id, FALSE);

    if (NULL === $definition) {
      throw new \InvalidArgumentException(sprintf('The AI provider "%s" is not installed.', $provider_id));
    }

    $keyless = '' === $api_key_env ? $this->keylessSetup($provider_id) : NULL;

    if (
      NULL !== $keyless
      && FALSE === $keyless->setUp()
    ) {
      throw new \InvalidArgumentException(sprintf('The AI provider "%s" could not be set up without a key. Set the API key variable input.', $provider_id));
    }

    if (NULL === $keyless) {
      $api_key_env = '' === $api_key_env ? $this->defaultEnvVariable($provider_id) : $api_key_env;
      $key_setting = '' !== $key_setting ? $key_setting : (string) ($this->setupData($provider_id)[self::KEY_CONFIG_NAME] ?? '');
      $key_setting = $this->keySettings->remember($provider_id, $key_setting);
      $key = $this->keys->ensure($this->keyId($provider_id), (string) $definition[self::LABEL] . ' API key', $api_key_env);

      if ('' === trim((string) $key->getKeyValue())) {
        $this->logger->warning('The key @key is empty, so the chat stays hidden until it has a value.', ['@key' => $key->id()]);
      }

      $this->configFactory->getEditable($definition[Assistant::PROVIDER_MODULE] . Assistant::PROVIDER_SETTINGS_SUFFIX)
        ->set($key_setting, $key->id())
        ->save();
    }

    $model_id = '' !== $model_id ? $model_id : $this->defaultModel($this->setupData($provider_id)[self::DEFAULT_MODELS] ?? []);

    if ('' === $model_id) {
      throw new \InvalidArgumentException(sprintf('The AI provider "%s" names no default model. Set the model input.', $provider_id));
    }

    foreach (self::OPERATION_TYPES as $operation_type) {
      $this->providerManager->defaultIfNone($operation_type, $provider_id, $model_id);
    }

    return $model_id;
  }

  /**
   * Returns the setup data of a fresh provider instance.
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return array<string, mixed>
   *   The setup data.
   */
  private function setupData(string $provider_id): array {
    /** @var \Drupal\ai\Plugin\ProviderProxy&\Drupal\ai\AiProviderInterface $provider */
    $provider = $this->providerManager->createInstance($provider_id);

    return $provider->getSetupData();
  }

  /**
   * Returns the first keyless setup that handles the provider.
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return \Drupal\openintranet_ai_assistant\Setup\KeylessSetupInterface|null
   *   The setup, or NULL when none handles the provider.
   */
  private function keylessSetup(string $provider_id): ?KeylessSetupInterface {
    foreach ($this->keylessSetups as $setup) {
      assert($setup instanceof KeylessSetupInterface);

      if (TRUE === $setup->applies($provider_id)) {
        return $setup;
      }
    }

    return NULL;
  }

  /**
   * Picks the provider's default model for the assistant.
   *
   * @param array<string, string> $default_models
   *   Default models keyed by operation type.
   *
   * @return string
   *   The model ID; empty when there is none.
   */
  private function defaultModel(array $default_models): string {
    foreach (self::OPERATION_TYPES as $operation_type) {
      if ('' !== ($default_models[$operation_type] ?? '')) {
        return $default_models[$operation_type];
      }
    }

    return '';
  }

}
