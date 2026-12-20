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
use Drupal\openintranet_ai_assistant\Setup\ProviderKeySettings;

/**
 * Decides whether an assistant can answer: provider, model and key in place.
 */
final class AssistantAvailability implements AssistantAvailabilityInterface {

  use StringTranslationTrait;

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AiProviderPluginManager $providerManager,
    private readonly ProviderKeySettings $keySettings,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function access(string $assistant_id): AccessResultInterface {
    $assistant = $this->entityTypeManager->getStorage('ai_assistant')->load($assistant_id);

    if (
      FALSE === $assistant instanceof AiAssistant
      || FALSE === $assistant->status()
    ) {
      $result = AccessResult::forbidden((string) $this->t('The assistant does not exist or is disabled.'))
        ->addCacheTags(['config:ai_assistant_list']);

      return NULL === $assistant ? $result : $result->addCacheableDependency($assistant);
    }

    $result = AccessResult::allowed()->addCacheableDependency($assistant);
    $provider_id = (string) $assistant->get('llm_provider');
    $model_id = (string) $assistant->get('llm_model');

    if ('__default__' === $provider_id) {
      $settings = $this->configFactory->get('ai.settings');
      $result->addCacheableDependency($settings);
      $provider_id = (string) ($settings->get('default_providers.chat.provider_id') ?? '');
      $model_id = (string) ($settings->get('default_providers.chat.model_id') ?? '');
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

    $provider_settings = $this->configFactory->get($definition['provider'] . '.settings');
    $result->addCacheableDependency($provider_settings)->addCacheableDependency($this->keySettings->config());
    $key_id = (string) ($provider_settings->get($this->keySettings->get($provider_id)) ?? '');

    if ('' !== $key_id) {
      $key = $this->entityTypeManager->getStorage('key')->load($key_id);

      if (FALSE === $key instanceof KeyInterface) {
        return $this->forbidden($result->addCacheTags(['config:key_list']), (string) $this->t('The AI provider key does not exist.'));
      }

      $result->addCacheableDependency($key);

      if ('' === trim((string) $key->getKeyValue())) {
        return $this->forbidden($result, (string) $this->t('The AI provider key is empty.'));
      }
    }

    /** @var \Drupal\ai\Plugin\ProviderProxy&\Drupal\ai\AiProviderInterface $provider */
    $provider = $this->providerManager->createInstance($provider_id);

    if (FALSE === in_array('chat', $provider->getSupportedOperationTypes(), TRUE)) {
      return $this->forbidden($result, (string) $this->t('The AI provider does not support chat.'));
    }

    if (FALSE === $provider->isUsable()) {
      return $this->forbidden($result, (string) $this->t('The AI provider is not set up.'));
    }

    return $result;
  }

  /**
   * Turns the collected cacheability into a forbidden result.
   */
  private function forbidden(AccessResultInterface $collected, string $reason): AccessResultInterface {
    return AccessResult::forbidden($reason)->addCacheableDependency($collected);
  }

}
