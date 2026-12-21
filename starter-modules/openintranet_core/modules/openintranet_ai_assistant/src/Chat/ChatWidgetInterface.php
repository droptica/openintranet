<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

/**
 * Renders the assistant's DeepChat block with the module's chat window.
 */
interface ChatWidgetInterface {

  /**
   * The theme hook of the chat window.
   */
  public const string THEME_HOOK = 'ai_deepchat__openintranet_assistant';

  /**
   * The DeepChat block setting that holds the chat processor configuration.
   */
  public const string PLUGIN_CONFIGURATION = 'plugin_configuration';

  /**
   * The method that prepares the chat block for rendering.
   */
  public const string PRE_RENDER = 'preRender';

  /**
   * Switches the built DeepChat block to the chat window.
   *
   * @param array<string, mixed> $build
   *   The DeepChat block render array.
   *
   * @return array<string, mixed>
   *   The render array; unchanged when it has no DeepChat settings.
   */
  public function preRender(array $build): array;

}
