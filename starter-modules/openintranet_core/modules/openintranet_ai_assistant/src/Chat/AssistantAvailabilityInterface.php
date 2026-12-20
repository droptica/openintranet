<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\Core\Access\AccessResultInterface;

/**
 * Decides whether an assistant can answer.
 */
interface AssistantAvailabilityInterface {

  /**
   * Returns allowed when the assistant has a usable provider and model.
   */
  public function access(string $assistant_id): AccessResultInterface;

}
