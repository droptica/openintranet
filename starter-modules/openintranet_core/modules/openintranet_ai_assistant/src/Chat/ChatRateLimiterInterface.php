<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

/**
 * Decides whether the current user may send another chat message.
 */
interface ChatRateLimiterInterface {

  /**
   * Registers one message, unless the user has used up the window.
   *
   * @return bool
   *   TRUE when the message may be sent.
   */
  public function attempt(): bool;

}
