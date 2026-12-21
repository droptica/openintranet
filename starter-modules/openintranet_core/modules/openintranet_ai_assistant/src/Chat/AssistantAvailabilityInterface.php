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
   *
   * @param string $assistant_id
   *   The AI assistant ID.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed or forbidden, the latter with the reason.
   */
  public function access(string $assistant_id): AccessResultInterface;

}
