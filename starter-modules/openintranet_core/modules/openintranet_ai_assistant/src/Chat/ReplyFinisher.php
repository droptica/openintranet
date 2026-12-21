<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Runs the reply processors over the agent's answer.
 */
final class ReplyFinisher implements ReplyFinisherInterface {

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
   * {@inheritdoc}
   */
  public function finish(ChatOutput $output): ?ChatOutput {
    $message = $output->getNormalized();

    if (
      FALSE === $message instanceof ChatMessage
      || Assistant::ASSISTANT_ROLE !== $message->getRole()
      || '' === trim($message->getText())
    ) {
      return NULL;
    }

    $message->setText($this->process($message->getText()));

    return $output;
  }

  /**
   * {@inheritdoc}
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
   *
   * @param string $text
   *   The text received so far.
   *
   * @return int
   *   The length of the leading part that may be released.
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
   *
   * @param string $text
   *   The reply text or a part of it.
   *
   * @return string
   *   The processed text.
   */
  private function process(string $text): string {
    foreach ($this->replyProcessors as $processor) {
      assert($processor instanceof ReplyProcessorInterface);
      $text = $processor->process($text);
    }

    return $text;
  }

}
