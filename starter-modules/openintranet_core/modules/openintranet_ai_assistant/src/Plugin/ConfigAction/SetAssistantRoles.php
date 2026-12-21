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
use Drupal\openintranet_ai_assistant\Setup\AssistantRolesInterface;
use Drupal\user\RoleInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Limits an assistant to roles and gives them the chat permissions.
 */
#[ConfigAction(
  id: self::ID,
  admin_label: new TranslatableMarkup('Set the roles of the Open Intranet assistant'),
  entity_types: [Assistant::ENTITY_TYPE],
)]
final class SetAssistantRoles implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  /**
   * The ID of the config action.
   */
  private const string ID = 'setOpenIntranetAssistantRoles';

  /**
   * Constructs the action.
   *
   * @param \Drupal\Core\Config\ConfigManagerInterface $configManager
   *   The config manager.
   * @param \Drupal\openintranet_ai_assistant\Setup\AssistantRolesInterface $assistantRoles
   *   Grants the chat permissions to roles.
   */
  public function __construct(
    private readonly ConfigManagerInterface $configManager,
    private readonly AssistantRolesInterface $assistantRoles,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $container->get(ConfigManagerInterface::class),
      $container->get(AssistantRolesInterface::class),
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
      throw new ConfigActionException(self::ID . ' needs an AI assistant and a comma-separated list of role IDs.');
    }

    $previous = array_keys(array_filter($assistant->get(Assistant::ROLES_PROPERTY) ?? []));

    try {
      $role_ids = match (TRUE) {
        '' !== trim($value) => $this->assistantRoles->parse($value),
        [] !== $previous => $previous,
        default => [RoleInterface::AUTHENTICATED_ID],
      };
    }
    catch (\InvalidArgumentException $e) {
      throw new ConfigActionException($e->getMessage(), 0, $e);
    }

    $assistant->set(Assistant::ROLES_PROPERTY, array_combine($role_ids, $role_ids));
    $assistant->save();
    $this->assistantRoles->grant($role_ids);
    $this->assistantRoles->revoke(array_diff($previous, $role_ids));
  }

}
