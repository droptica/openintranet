<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai\OperationType\Chat\StreamedChatMessageIteratorInterface;
use Drupal\ai_assistant_api\Service\AgentRunner;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\openintranet_ai_assistant\Assistant;
use Psr\Log\LoggerInterface;

/**
 * Runs the assistant's agent to a finished, readable reply.
 */
final class AgentRunnerDecorator {

  use StringTranslationTrait;

  /**
   * Constructs the decorator.
   *
   * @param \Drupal\ai_assistant_api\Service\AgentRunner $inner
   *   The decorated runner.
   * @param \Drupal\openintranet_ai_assistant\Chat\AgentContinuationInterface $continuation
   *   Continues unfinished threads.
   * @param \Drupal\openintranet_ai_assistant\Chat\ReplyFinisherInterface $finisher
   *   Processes the answer.
   * @param \Drupal\openintranet_ai_assistant\Chat\ChatRateLimiterInterface $rateLimiter
   *   The per-user message limit.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\openintranet_ai_assistant\Chat\ClientConnectionInterface $connection
   *   The browser connection of a streamed reply.
   * @param \Psr\Log\LoggerInterface $logger
   *   The module's logger.
   */
  public function __construct(
    private readonly AgentRunner $inner,
    private readonly AgentContinuationInterface $continuation,
    private readonly ReplyFinisherInterface $finisher,
    private readonly ChatRateLimiterInterface $rateLimiter,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountInterface $currentUser,
    private readonly ClientConnectionInterface $connection,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Runs the agent, continuing it until its thread is finished.
   *
   * @param string $agent_id
   *   The agent ID.
   * @param array<int, array{role: string, message: string}> $chat_history
   *   The chat history.
   * @param array<string, mixed> $defaults
   *   Provider, model and configuration.
   * @param string $job_id
   *   The thread ID.
   * @param bool $verbose_mode
   *   Whether the agent runs one loop per call.
   * @param array<string, mixed> $context
   *   The assistant context.
   * @param bool $streaming
   *   Whether the output is streamed.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput
   *   The reply.
   */
  public function runAsAgent(
    string $agent_id,
    array $chat_history,
    array $defaults,
    string $job_id,
    bool $verbose_mode = FALSE,
    array $context = [],
    bool $streaming = FALSE,
  ): ChatOutput {
    $agents = $this->configFactory->get(Assistant::SETTINGS)->get(Assistant::AGENTS) ?? [];

    if (FALSE === in_array($agent_id, $agents, TRUE)) {
      return $this->inner->runAsAgent($agent_id, $chat_history, $defaults, $job_id, $verbose_mode, $context, $streaming);
    }

    if (FALSE === $this->currentUser->hasPermission(Assistant::PERMISSION)) {
      return $this->reply((string) $this->t('You do not have access to the assistant.'), $streaming);
    }

    if (FALSE === $this->rateLimiter->attempt()) {
      return $this->reply((string) $this->t('You have sent a lot of messages to the assistant. Please take a short break and try again later.'), $streaming);
    }

    $output = $this->inner->runAsAgent($agent_id, $chat_history, $defaults, $job_id, $verbose_mode, $context, $streaming);

    if (TRUE === $verbose_mode) {
      return $output;
    }

    if (TRUE === $streaming) {
      return new ChatOutput(new ReplyStream($this->streamReply($output)), [], []);
    }

    $output = $this->continuation->complete($this->inner, $agent_id, $defaults, $job_id, $context, $output);

    if (NULL === $output) {
      return $this->reply($this->unfinished());
    }

    return $this->finisher->finish($output) ?? $this->reply($this->unavailable());
  }

  /**
   * Streams the processed reply of a streamed run.
   *
   * The ai_agents module runs tool rounds inside the stream, so there is
   * nothing to continue.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The output of a streamed run.
   *
   * @return \Generator<int, string>
   *   The reply text in segments.
   */
  private function streamReply(ChatOutput $output): \Generator {
    $texts = $this->texts($output);
    $answered = FALSE;

    try {
      foreach ($this->finisher->stream($texts) as $segment) {
        $answered = $answered || '' !== trim($segment);

        yield $segment;
      }
    }
    catch (\Throwable $e) {
      $this->logger->error('The streamed assistant reply failed: @message', ['@message' => $e->getMessage()]);

      yield (TRUE === $answered ? "\n\n" : '') . $this->unavailable();

      return;
    }

    if (
      FALSE === $answered
      && TRUE !== $texts->getReturn()
    ) {
      yield $this->unavailable();
    }
  }

  /**
   * Returns the assistant text of a run, until the browser goes away.
   *
   * AgentRunner returns the user's question as output when the model call
   * failed.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The output of a run.
   *
   * @return \Generator<int, string, mixed, bool>
   *   The text chunks; returns TRUE when the browser closed the connection.
   */
  private function texts(ChatOutput $output): \Generator {
    $this->connection->keepRunningOnAbort();
    $reply = $output->getNormalized();

    if ($reply instanceof StreamedChatMessageIteratorInterface) {
      foreach ($reply as $chunk) {
        if (TRUE === $this->connection->aborted()) {
          return TRUE;
        }

        yield $chunk->getText();
      }
    }
    elseif (Assistant::ASSISTANT_ROLE === $reply->getRole()) {
      yield $reply->getText();
    }

    return FALSE;
  }

  /**
   * The reply when the agent did not finish within the allowed rounds.
   *
   * @return string
   *   The translated message.
   */
  private function unfinished(): string {
    return (string) $this->t('The assistant could not finish within the allowed steps. Please try a shorter or more specific question.');
  }

  /**
   * The reply when the model gave no answer.
   *
   * @return string
   *   The translated message.
   */
  private function unavailable(): string {
    return (string) $this->t('The assistant is unavailable right now. Please try again in a moment.');
  }

  /**
   * Builds an assistant reply that did not come from the model.
   *
   * DeepChat reads a streamed request's response only as a stream.
   *
   * @param string $text
   *   The reply text.
   * @param bool $streaming
   *   Whether the reply must be a stream.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput
   *   The output carrying the text.
   */
  private function reply(string $text, bool $streaming = FALSE): ChatOutput {
    $message = TRUE === $streaming
      ? new ReplyStream(new \ArrayIterator([$text]))
      : new ChatMessage(Assistant::ASSISTANT_ROLE, $text);

    return new ChatOutput($message, [$text], []);
  }

}
