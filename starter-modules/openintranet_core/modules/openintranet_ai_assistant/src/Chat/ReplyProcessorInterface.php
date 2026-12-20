<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

/**
 * Rewrites the assistant's final reply before the user sees it.
 */
interface ReplyProcessorInterface {

  /**
   * Processes the reply text.
   *
   * Streamed replies arrive in parts; a link is held back until complete, for
   * up to 2 KB.
   *
   * @param string $reply
   *   The reply as markdown.
   *
   * @return string
   *   The processed reply.
   */
  public function process(string $reply): string;

}
