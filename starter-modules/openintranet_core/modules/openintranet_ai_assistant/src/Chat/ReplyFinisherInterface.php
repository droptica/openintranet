<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatOutput;

/**
 * Runs the reply processors over the agent's answer.
 */
interface ReplyFinisherInterface {

  /**
   * Processes the answer, or returns NULL when the model gave none.
   *
   * AgentRunner returns the user's question as output when the model call
   * fails.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The agent output.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput|null
   *   The output with the processed text, or NULL when the model gave no
   *   answer.
   */
  public function finish(ChatOutput $output): ?ChatOutput;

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
  public function stream(\Generator $texts): \Generator;

}
