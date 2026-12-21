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
final class AgentContinuation implements AgentContinuationInterface {

  /**
   * Tempstore collection where AgentRunner keeps unfinished threads.
   */
  private const string THREADS = 'ai_assistant_threads';

  /**
   * Constructs the service.
   *
   * @param \Drupal\Core\TempStore\PrivateTempStoreFactory $tempStoreFactory
   *   The private tempstore factory.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly PrivateTempStoreFactory $tempStoreFactory,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function complete(AgentRunner $runner, string $agent_id, array $defaults, string $job_id, array $context, ChatOutput $output): ?ChatOutput {
    $threads = $this->tempStoreFactory->get(self::THREADS);
    $max_rounds = (int) $this->configFactory->get(Assistant::SETTINGS)->get(Assistant::MAX_CONTINUE_ROUNDS);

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
