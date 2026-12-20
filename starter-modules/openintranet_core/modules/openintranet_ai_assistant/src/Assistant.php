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

}
