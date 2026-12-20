<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai_assistant_api\Service\AgentRunner;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Runs an agent again until its thread is finished.
 */
final class AgentContinuation {

  /**
   * Tempstore collection where AgentRunner keeps unfinished threads.
   */
  private const string THREADS = 'ai_assistant_threads';

  /**
   * Constructs the service.
   */
  public function __construct(
    private readonly PrivateTempStoreFactory $tempStoreFactory,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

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
  public function complete(AgentRunner $runner, string $agent_id, array $defaults, string $job_id, array $context, ChatOutput $output): ?ChatOutput {
    $threads = $this->tempStoreFactory->get(self::THREADS);
    $max_rounds = (int) $this->configFactory->get(Assistant::SETTINGS)->get('max_continue_rounds');

    try {
      for ($round = 0; $round < $max_rounds && NULL !== $threads->get($job_id); $round++) {
        $output = $runner->runAsAgent($agent_id, [], $defaults, $job_id, FALSE, $context);
      }
    }
    catch (\Throwable $e) {
      $threads->delete($job_id);

      throw $e;
    }

    if (NULL !== $threads->get($job_id)) {
      $threads->delete($job_id);

      return NULL;
    }

    return $output;
  }

}
