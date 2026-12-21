<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai_assistant_api\Service\AgentRunner;

/**
 * Runs an agent again until its thread is finished.
 */
interface AgentContinuationInterface {

  /**
   * Continues the thread for up to the configured number of rounds.
   *
   * @param \Drupal\ai_assistant_api\Service\AgentRunner $runner
   *   The runner that started the thread.
   * @param string $agent_id
   *   The agent ID.
   * @param array<string, mixed> $defaults
   *   Provider, model and configuration.
   * @param string $job_id
   *   The thread ID.
   * @param array<string, mixed> $context
   *   The assistant context.
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The output of the first run.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput|null
   *   The output once the thread is finished, or NULL when it still is not;
   *   the unfinished thread is then dropped.
   */
  public function complete(AgentRunner $runner, string $agent_id, array $defaults, string $job_id, array $context, ChatOutput $output): ?ChatOutput;

}
