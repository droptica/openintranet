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
use Drupal\openintranet_ai_assistant\Setup\ProviderConfiguratorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Connects an assistant to an AI provider, its key and a model.
 */
#[ConfigAction(
  id: 'setupOpenIntranetAssistantProvider',
  admin_label: new TranslatableMarkup('Set up the AI provider of the Open Intranet assistant'),
  entity_types: ['ai_assistant'],
)]
final class SetupAssistantProvider implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  /**
   * Constructs the action.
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
      throw new ConfigActionException('setupOpenIntranetAssistantProvider needs an AI assistant and a map of values.');
    }

    $provider_id = trim((string) ($value['provider'] ?? ''));

    try {
      $model_id = $this->providerConfigurator->configure(
        $provider_id,
        trim((string) ($value['model'] ?? '')),
        trim((string) ($value['api_key_env'] ?? '')),
        trim((string) ($value['key_setting'] ?? '')),
      );
    }
    catch (\InvalidArgumentException $e) {
      throw new ConfigActionException($e->getMessage(), 0, $e);
    }

    $assistant->set('llm_provider', $provider_id);
    $assistant->set('llm_model', $model_id);
    $assistant->save();
  }

}
