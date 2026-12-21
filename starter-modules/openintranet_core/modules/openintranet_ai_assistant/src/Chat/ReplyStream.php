<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\StreamedChatMessage;
use Drupal\ai\OperationType\Chat\StreamedChatMessageIterator;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Streams reply text as assistant chunks.
 *
 * The provider streams inside it already went through ai's URL buffer and
 * hostname filter.
 */
final class ReplyStream extends StreamedChatMessageIterator {

  /**
   * {@inheritdoc}
   */
  public function getIterator(): \Generator {
    foreach ($this->iterator as $text) {
      yield new StreamedChatMessage(Assistant::ASSISTANT_ROLE, $text, []);
    }
  }

}
