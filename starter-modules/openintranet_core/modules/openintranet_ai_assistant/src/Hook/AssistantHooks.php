<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Hook;

use Drupal\block\BlockInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Assistant;
use Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface;
use Drupal\openintranet_ai_assistant\Chat\ChatWidgetInterface;

/**
 * Hooks of the Open Intranet AI Assistant.
 */
final class AssistantHooks {

  /**
   * The hook that decides who may view a block.
   */
  private const string BLOCK_ACCESS = 'block_access';

  /**
   * The hook that alters the view of the chat block.
   */
  private const string BLOCK_VIEW_ALTER = 'block_view_ai_deepchat_block_alter';

  /**
   * The hook that declares theme hooks.
   */
  private const string THEME = 'theme';

  /**
   * The hook that alters the modules which style the chat.
   */
  private const string STYLE_MODULES_ALTER = 'ai_chatbot_style_modules_alter';

  /**
   * The plugin ID of the chat block.
   */
  private const string CHAT_BLOCK = 'ai_deepchat_block';

  /**
   * The theme hook the chat theme hook extends.
   */
  private const string BASE_HOOK = 'ai_deepchat';

  /**
   * The theme variable with the block settings.
   */
  private const string SETTINGS_VARIABLE = 'settings';

  /**
   * The theme variable with the DeepChat settings.
   */
  private const string DEEPCHAT_SETTINGS_VARIABLE = 'deepchat_settings';

  /**
   * The theme variable with the active theme.
   */
  private const string CURRENT_THEME_VARIABLE = 'current_theme';

  /**
   * The key of the settings of a block.
   */
  private const string BLOCK_SETTINGS = 'settings';

  /**
   * The plugin setting that names the assistant.
   */
  private const string ASSISTANT_ID = 'assistant_id';

  /**
   * The block setting with where the chat sits.
   */
  private const string PLACEMENT = 'placement';

  /**
   * The placement in the toolbar.
   */
  private const string TOOLBAR_PLACEMENT = 'toolbar';

  /**
   * Constructs the hooks.
   *
   * @param \Drupal\openintranet_ai_assistant\Chat\AssistantAvailabilityInterface $availability
   *   Decides whether the assistant can answer.
   */
  public function __construct(
    private readonly AssistantAvailabilityInterface $availability,
  ) {}

  /**
   * Implements hook_block_access().
   *
   * @param \Drupal\block\BlockInterface $block
   *   The block.
   * @param string $operation
   *   The operation, e.g. "view".
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user asking for access.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Forbidden when the user may not chat or the assistant cannot answer;
   *   neutral otherwise.
   */
  #[Hook(self::BLOCK_ACCESS)]
  public function blockAccess(BlockInterface $block, string $operation, AccountInterface $account): AccessResultInterface {
    if (
      Assistant::VIEW_OPERATION !== $operation
      || self::CHAT_BLOCK !== $block->getPluginId()
      || FALSE === $this->isAssistantChat($block->get(self::BLOCK_SETTINGS))
    ) {
      return AccessResult::neutral();
    }

    if (FALSE === $account->hasPermission(Assistant::PERMISSION)) {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    $availability = $this->availability->access(Assistant::ID);

    // orIf() would drop the cacheability of a neutral result with max-age 0.
    return (TRUE === $availability->isForbidden() ? AccessResult::forbidden() : AccessResult::neutral())
      ->addCacheableDependency($availability)
      ->cachePerPermissions();
  }

  /**
   * Implements hook_block_view_BASE_BLOCK_ID_alter() for ai_deepchat_block.
   *
   * @param array<string, mixed> $build
   *   The block render array.
   * @param \Drupal\Core\Block\BlockPluginInterface $block
   *   The block plugin.
   */
  #[Hook(self::BLOCK_VIEW_ALTER)]
  public function deepChatBlockViewAlter(array &$build, BlockPluginInterface $block): void {
    $configuration = $block->getConfiguration();

    if (
      FALSE === $this->isAssistantChat($configuration)
      || self::TOOLBAR_PLACEMENT === ($configuration[self::PLACEMENT] ?? NULL)
    ) {
      return;
    }

    $build['#pre_render'][] = ChatWidgetInterface::class . ':' . ChatWidgetInterface::PRE_RENDER;
  }

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hook definitions.
   */
  #[Hook(self::THEME)]
  public function theme(): array {
    return [
      ChatWidgetInterface::THEME_HOOK => [
        'base hook' => self::BASE_HOOK,
        'variables' => [
          self::SETTINGS_VARIABLE => [],
          self::DEEPCHAT_SETTINGS_VARIABLE => [],
          self::CURRENT_THEME_VARIABLE => '',
        ],
      ],
    ];
  }

  /**
   * Implements hook_ai_chatbot_style_modules_alter().
   *
   * @param string[] $modules
   *   Modules whose deepchat_styles folder offers chat styles.
   */
  #[Hook(self::STYLE_MODULES_ALTER)]
  public function chatbotStyleModulesAlter(array &$modules): void {
    $modules[] = Assistant::MODULE;
  }

  /**
   * Whether a DeepChat block's settings point at this module's assistant.
   *
   * @param array<string, mixed> $settings
   *   The block settings or configuration.
   *
   * @return bool
   *   TRUE when the block shows this module's assistant.
   */
  private function isAssistantChat(array $settings): bool {
    return Assistant::ID === ($settings[ChatWidgetInterface::PLUGIN_CONFIGURATION][self::ASSISTANT_ID] ?? NULL);
  }

}
