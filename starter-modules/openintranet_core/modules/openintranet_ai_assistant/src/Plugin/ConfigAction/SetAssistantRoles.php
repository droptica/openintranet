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
use Drupal\openintranet_ai_assistant\Setup\AssistantRoles;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Limits an assistant to roles and gives them the chat permissions.
 */
#[ConfigAction(
  id: 'setOpenIntranetAssistantRoles',
  admin_label: new TranslatableMarkup('Set the roles of the Open Intranet assistant'),
  entity_types: ['ai_assistant'],
)]
final class SetAssistantRoles implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  /**
   * Constructs the action.
   */
  public function __construct(
    private readonly ConfigManagerInterface $configManager,
    private readonly AssistantRoles $assistantRoles,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $container->get(ConfigManagerInterface::class),
      $container->get(AssistantRoles::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function apply(string $configName, mixed $value): void {
    $assistant = $this->configManager->loadConfigEntityByName($configName);

    if (
      FALSE === $assistant instanceof AiAssistant
      || FALSE === is_string($value)
    ) {
      throw new ConfigActionException('setOpenIntranetAssistantRoles needs an AI assistant and a comma-separated list of role IDs.');
    }

    try {
      $role_ids = $this->assistantRoles->parse($value);
    }
    catch (\InvalidArgumentException $e) {
      throw new ConfigActionException($e->getMessage(), 0, $e);
    }

    $previous = array_keys($assistant->get('roles') ?? []);
    $assistant->set('roles', array_combine($role_ids, $role_ids));
    $assistant->save();
    $this->assistantRoles->grant($role_ids);
    $this->assistantRoles->revoke(array_diff($previous, $role_ids));
  }

}
