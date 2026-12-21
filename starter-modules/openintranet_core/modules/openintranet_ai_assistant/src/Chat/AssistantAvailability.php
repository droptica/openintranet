<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\key\KeyInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Setup\EnvKeyProvisionerInterface;
use Drupal\openintranet_ai_assistant\Setup\ProviderKeySettingsInterface;

/**
 * Decides whether an assistant can answer: provider, model and key in place.
 */
final class AssistantAvailability implements AssistantAvailabilityInterface {

  use StringTranslationTrait;

  /**
   * The only key provider whose value the key's cache tags cover.
   */
  private const string CONFIG_KEY_PROVIDER = 'config';

  /**
   * The cache tag of the list of assistants.
   */
  private const string ASSISTANT_LIST_TAG = 'config:ai_assistant_list';

  /**
   * The cache tag of the list of keys.
   */
  private const string KEY_LIST_TAG = 'config:key_list';

  /**
   * The provider ID that stands for the default provider of the AI module.
   */
  private const string DEFAULT_PROVIDER = '__default__';

  /**
   * The settings of the AI module.
   */
  private const string AI_SETTINGS = 'ai.settings';

  /**
   * The AI setting with the default chat provider.
   */
  private const string DEFAULT_PROVIDER_SETTING = 'default_providers.chat.provider_id';

  /**
   * The AI setting with the default chat model.
   */
  private const string DEFAULT_MODEL_SETTING = 'default_providers.chat.model_id';

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\ai\AiProviderPluginManager $providerManager
   *   The AI provider plugin manager.
   * @param \Drupal\openintranet_ai_assistant\Setup\ProviderKeySettingsInterface $keySettings
   *   Where each provider keeps its key.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AiProviderPluginManager $providerManager,
    private readonly ProviderKeySettingsInterface $keySettings,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function access(string $assistant_id): AccessResultInterface {
    $assistant = $this->entityTypeManager->getStorage(Assistant::ENTITY_TYPE)->load($assistant_id);

    if (
      FALSE === $assistant instanceof AiAssistant
      || FALSE === $assistant->status()
    ) {
      $result = AccessResult::forbidden((string) $this->t('The assistant does not exist or is disabled.'))
        ->addCacheTags([self::ASSISTANT_LIST_TAG]);

      return NULL === $assistant ? $result : $result->addCacheableDependency($assistant);
    }

    $result = AccessResult::allowed()->addCacheableDependency($assistant);
    $provider_id = (string) $assistant->get(Assistant::PROVIDER_PROPERTY);
    $model_id = (string) $assistant->get(Assistant::MODEL_PROPERTY);

    if (self::DEFAULT_PROVIDER === $provider_id) {
      $settings = $this->configFactory->get(self::AI_SETTINGS);
      $result->addCacheableDependency($settings);
      $provider_id = (string) ($settings->get(self::DEFAULT_PROVIDER_SETTING) ?? '');
      $model_id = (string) ($settings->get(self::DEFAULT_MODEL_SETTING) ?? '');
    }

    if ('' === $provider_id) {
      return $this->forbidden($result, (string) $this->t('No AI provider is set for the assistant.'));
    }

    if ('' === $model_id) {
      return $this->forbidden($result, (string) $this->t('No model is set for the assistant.'));
    }

    $definition = $this->providerManager->getDefinition($provider_id, FALSE);

    if (NULL === $definition) {
      return $this->forbidden($result, (string) $this->t('The AI provider is not installed.'));
    }

    $provider_settings = $this->configFactory->get($definition[Assistant::PROVIDER_MODULE] . Assistant::PROVIDER_SETTINGS_SUFFIX);
    $result->addCacheableDependency($provider_settings)->addCacheableDependency($this->keySettings->config());
    $key_id = (string) ($provider_settings->get($this->keySettings->get($provider_id)) ?? '');

    if ('' !== $key_id) {
      $key = $this->entityTypeManager->getStorage(EnvKeyProvisionerInterface::KEY_ENTITY_TYPE)->load($key_id);

      if (FALSE === $key instanceof KeyInterface) {
        return $this->forbidden($result->addCacheTags([self::KEY_LIST_TAG]), (string) $this->t('The AI provider key does not exist.'));
      }

      $result->addCacheableDependency($key);

      if (self::CONFIG_KEY_PROVIDER !== $key->get(EnvKeyProvisionerInterface::KEY_PROVIDER_PROPERTY)) {
        $result->mergeCacheMaxAge(0);
      }

      if ('' === trim((string) $key->getKeyValue())) {
        return $this->forbidden($result, (string) $this->t('The AI provider key is empty.'));
      }
    }

    /** @var \Drupal\ai\Plugin\ProviderProxy&\Drupal\ai\AiProviderInterface $provider */
    $provider = $this->providerManager->createInstance($provider_id);

    if (FALSE === in_array(Assistant::CHAT_OPERATION, $provider->getSupportedOperationTypes(), TRUE)) {
      return $this->forbidden($result, (string) $this->t('The AI provider does not support chat.'));
    }

    if (FALSE === $provider->isUsable()) {
      return $this->forbidden($result, (string) $this->t('The AI provider is not set up.'));
    }

    return $result;
  }

  /**
   * Turns the collected cacheability into a forbidden result.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $collected
   *   The result with the cacheability collected so far.
   * @param string $reason
   *   Why the assistant cannot answer.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The forbidden result.
   */
  private function forbidden(AccessResultInterface $collected, string $reason): AccessResultInterface {
    return AccessResult::forbidden($reason)->addCacheableDependency($collected);
  }

}
