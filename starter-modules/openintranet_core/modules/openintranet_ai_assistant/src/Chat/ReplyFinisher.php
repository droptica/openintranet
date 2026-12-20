<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;

/**
 * Runs the reply processors over the agent's answer.
 */
final class ReplyFinisher {

  /**
   * A markdown link at the end of the text that may still be incomplete.
   */
  private const string OPEN_LINK = '/\[[^\]\n]*(?:\](?:\([^)\s]*)?)?\z/';

  /**
   * Longest text held back waiting for a link to close.
   */
  private const int MAX_HELD = 2048;

  /**
   * Constructs the service.
   *
   * @param iterable<\Drupal\openintranet_ai_assistant\Chat\ReplyProcessorInterface> $replyProcessors
   *   The reply processors, highest priority first.
   */
  public function __construct(
    private readonly iterable $replyProcessors,
  ) {}

  /**
   * Processes the answer, or returns NULL when the model gave none.
   *
   * AgentRunner returns the user's question as output when the model call
   * fails.
   */
  public function finish(ChatOutput $output): ?ChatOutput {
    $message = $output->getNormalized();

    if (
      FALSE === $message instanceof ChatMessage
      || 'assistant' !== $message->getRole()
      || '' === trim($message->getText())
    ) {
      return NULL;
    }

    $message->setText($this->process($message->getText()));

    return $output;
  }

  /**
   * Processes streamed text, holding back links until they are complete.
   *
   * Text is held back for at most 2 KB; a held link is dropped when the reply
   * was cut short.
   *
   * @param \Generator<int, string, mixed, bool> $texts
   *   The reply text in chunks; returns TRUE when the reply was cut short.
   *
   * @return \Generator<int, string>
   *   The processed text in segments.
   */
  public function stream(\Generator $texts): \Generator {
    $pending = '';

    foreach ($texts as $text) {
      $pending .= $text;
      $cut = $this->releasable($pending);

      if (0 < $cut) {
        yield $this->process(substr($pending, 0, $cut));
        $pending = substr($pending, $cut);
      }
    }

    if (
      '' !== $pending
      && TRUE !== $texts->getReturn()
    ) {
      yield $this->process($pending);
    }
  }

  /**
   * Returns how many leading bytes contain no unfinished link.
   */
  private function releasable(string $text): int {
    if (1 !== preg_match(self::OPEN_LINK, $text, $match, PREG_OFFSET_CAPTURE)) {
      return strlen($text);
    }

    $start = $match[0][1];

    return strlen($text) - $start > self::MAX_HELD ? strlen($text) : $start;
  }

  /**
   * Runs the processors over a reply or a part of one.
   */
  private function process(string $text): string {
    foreach ($this->replyProcessors as $processor) {
      assert($processor instanceof ReplyProcessorInterface);
      $text = $processor->process($text);
    }

    return $text;
  }

}
