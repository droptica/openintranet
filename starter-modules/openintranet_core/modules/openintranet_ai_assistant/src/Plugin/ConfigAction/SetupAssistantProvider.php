<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Plugin\ConfigAction;

use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\Core\Config\Action\Attribute\ConfigAction;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\Core\Config\Action\ConfigActionPluginInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Setup\ProviderConfiguratorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Connects an assistant to an AI provider, its key and a model.
 */
#[ConfigAction(
  id: self::ID,
  admin_label: new TranslatableMarkup('Set up the AI provider of the Open Intranet assistant'),
  entity_types: [Assistant::ENTITY_TYPE],
)]
final class SetupAssistantProvider implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  /**
   * The ID of the config action.
   */
  private const string ID = 'setupOpenIntranetAssistantProvider';

  /**
   * The value that names the AI provider.
   */
  private const string PROVIDER = 'provider';

  /**
   * The value that names the model.
   */
  private const string MODEL = 'model';

  /**
   * The value that names the environment variable with the API key.
   */
  private const string API_KEY_ENV = 'api_key_env';

  /**
   * The value that names the provider setting holding the key.
   */
  private const string KEY_SETTING = 'key_setting';

  /**
   * Constructs the action.
   *
   * @param \Drupal\Core\Config\ConfigManagerInterface $configManager
   *   The config manager.
   * @param \Drupal\openintranet_ai_assistant\Setup\ProviderConfiguratorInterface $providerConfigurator
   *   Connects a provider to its key and model.
   */
  public function __construct(
    private readonly ConfigManagerInterface $configManager,
    private readonly ProviderConfiguratorInterface $providerConfigurator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $container->get(ConfigManagerInterface::class),
      $container->get(ProviderConfiguratorInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function apply(string $configName, mixed $value): void {
    $assistant = $this->configManager->loadConfigEntityByName($configName);

    if (
      FALSE === $assistant instanceof AiAssistant
      || FALSE === is_array($value)
    ) {
      throw new ConfigActionException(self::ID . ' needs an AI assistant and a map of values.');
    }

    $provider_id = trim((string) ($value[self::PROVIDER] ?? ''));

    try {
      $model_id = $this->providerConfigurator->configure(
        $provider_id,
        trim((string) ($value[self::MODEL] ?? '')),
        trim((string) ($value[self::API_KEY_ENV] ?? '')),
        trim((string) ($value[self::KEY_SETTING] ?? '')),
      );
    }
    catch (\InvalidArgumentException $e) {
      throw new ConfigActionException($e->getMessage(), 0, $e);
    }

    $assistant->set(Assistant::PROVIDER_PROPERTY, $provider_id);
    $assistant->set(Assistant::MODEL_PROPERTY, $model_id);
    $assistant->save();
  }

}
