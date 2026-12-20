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
use Drupal\openintranet_ai_assistant\Chat\ChatWidget;

/**
 * Hooks of the Open Intranet AI Assistant.
 */
final class AssistantHooks {

  /**
   * Constructs the hooks.
   */
  public function __construct(
    private readonly AssistantAvailabilityInterface $availability,
  ) {}

  /**
   * Implements hook_block_access().
   */
  #[Hook('block_access')]
  public function blockAccess(BlockInterface $block, string $operation, AccountInterface $account): AccessResultInterface {
    if (
      'view' !== $operation
      || 'ai_deepchat_block' !== $block->getPluginId()
      || FALSE === $this->isAssistantChat($block->get('settings'))
    ) {
      return AccessResult::neutral();
    }

    $permission = AccessResult::forbiddenIf(FALSE === $account->hasPermission(Assistant::PERMISSION))
      ->cachePerPermissions();
    $availability = $this->availability->access(Assistant::ID);

    if (FALSE === $availability->isForbidden()) {
      $availability = AccessResult::neutral()->addCacheableDependency($availability);
    }

    return $permission->orIf($availability);
  }

  /**
   * Implements hook_block_view_BASE_BLOCK_ID_alter() for ai_deepchat_block.
   */
  #[Hook('block_view_ai_deepchat_block_alter')]
  public function deepChatBlockViewAlter(array &$build, BlockPluginInterface $block): void {
    $configuration = $block->getConfiguration();

    if (
      FALSE === $this->isAssistantChat($configuration)
      || 'toolbar' === ($configuration['placement'] ?? NULL)
    ) {
      return;
    }

    $build['#pre_render'][] = ChatWidget::class . ':preRender';
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      ChatWidget::THEME_HOOK => [
        'base hook' => 'ai_deepchat',
        'variables' => [
          'settings' => [],
          'deepchat_settings' => [],
          'current_theme' => '',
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
  #[Hook('ai_chatbot_style_modules_alter')]
  public function chatbotStyleModulesAlter(array &$modules): void {
    $modules[] = 'openintranet_ai_assistant';
  }

  /**
   * Whether a DeepChat block's settings point at this module's assistant.
   */
  private function isAssistantChat(array $settings): bool {
    return Assistant::ID === ($settings['plugin_configuration']['assistant_id'] ?? NULL);
  }

}
