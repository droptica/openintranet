<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant;

/**
 * IDs every part of the module shares.
 */
final class Assistant {

  /**
   * The assistant and the agent this module ships; they share the ID.
   */
  public const string ID = 'openintranet_assistant';

  /**
   * Lets a user chat with the assistant and its tools.
   */
  public const string PERMISSION = 'use openintranet assistant';

  /**
   * The module's settings.
   */
  public const string SETTINGS = 'openintranet_ai_assistant.settings';

  /**
   * The entity type ID of AI assistants.
   */
  public const string ENTITY_TYPE = 'ai_assistant';

  /**
   * The machine name of this module.
   */
  public const string MODULE = 'openintranet_ai_assistant';

  /**
   * The setting with the IDs of the agents the assistant guards.
   */
  public const string AGENTS = 'agents';

  /**
   * The setting with the messages one user may send per period.
   */
  public const string FLOOD_LIMIT = 'flood_limit';

  /**
   * The setting with the length of that period in seconds.
   */
  public const string FLOOD_WINDOW = 'flood_window';

  /**
   * The setting with the extra runs an unfinished answer may get.
   */
  public const string MAX_CONTINUE_ROUNDS = 'max_continue_rounds';

  /**
   * The setting that maps each provider to the setting holding its key.
   */
  public const string PROVIDER_KEY_SETTINGS = 'provider_key_settings';

  /**
   * The setting that turns streaming of replies on.
   */
  public const string STREAM = 'stream';

  /**
   * The setting with the suggested questions.
   */
  public const string SUGGESTIONS = 'suggestions';

  /**
   * The entity access operation for reading.
   */
  public const string VIEW_OPERATION = 'view';

  /**
   * The role of a chat message written by the assistant.
   */
  public const string ASSISTANT_ROLE = 'assistant';

  /**
   * The AI operation type of a chat.
   */
  public const string CHAT_OPERATION = 'chat';

  /**
   * The assistant property that names its AI provider.
   */
  public const string PROVIDER_PROPERTY = 'llm_provider';

  /**
   * The assistant property that names its model.
   */
  public const string MODEL_PROPERTY = 'llm_model';

  /**
   * The assistant property that lists the roles allowed to use it.
   */
  public const string ROLES_PROPERTY = 'roles';

  /**
   * The key of an AI provider definition that names its module.
   */
  public const string PROVIDER_MODULE = 'provider';

  /**
   * The suffix of a provider module's settings object name.
   */
  public const string PROVIDER_SETTINGS_SUFFIX = '.settings';

}
