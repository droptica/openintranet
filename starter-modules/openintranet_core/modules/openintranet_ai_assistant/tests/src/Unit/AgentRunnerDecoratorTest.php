<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\ChatOutput;
use Drupal\ai_assistant_api\Service\AgentRunner;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\TempStore\PrivateTempStore;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\openintranet_ai_assistant\Chat\AgentContinuation;
use Drupal\openintranet_ai_assistant\Chat\AgentRunnerDecorator;
use Drupal\openintranet_ai_assistant\Chat\ChatRateLimiterInterface;
use Drupal\openintranet_ai_assistant\Chat\ClientConnectionInterface;
use Drupal\openintranet_ai_assistant\Chat\ReplyFinisher;
use Drupal\openintranet_ai_assistant\Chat\ReplyProcessorInterface;
use Drupal\openintranet_ai_assistant\Chat\ReplyStream;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * Tests the agent runner decorator.
 */
#[CoversClass(AgentRunnerDecorator::class)]
#[CoversClass(AgentContinuation::class)]
#[CoversClass(ReplyFinisher::class)]
#[CoversClass(ReplyStream::class)]
#[Group('openintranet_ai_assistant')]
final class AgentRunnerDecoratorTest extends UnitTestCase {

  /**
   * The decorated runner.
   */
  private AgentRunner&MockObject $inner;

  /**
   * The thread tempstore.
   */
  private PrivateTempStore&MockObject $threads;

  /**
   * The rate limiter.
   */
  private ChatRateLimiterInterface&MockObject $rateLimiter;

  /**
   * The browser connection.
   */
  private ClientConnectionInterface&MockObject $connection;

  /**
   * The module's logger.
   */
  private LoggerInterface&MockObject $logger;

  /**
   * Whether the current user has the assistant permission.
   */
  private bool $permitted = TRUE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->inner = $this->createMock(AgentRunner::class);
    $this->threads = $this->createMock(PrivateTempStore::class);
    $this->rateLimiter = $this->createMock(ChatRateLimiterInterface::class);
    $this->connection = $this->createMock(ClientConnectionInterface::class);
    $this->logger = $this->createMock(LoggerInterface::class);
  }

  /**
   * Tests that other agents pass through untouched.
   */
  public function testOtherAgent(): void {
    $output = $this->chatOutput('assistant', 'https://example.com/x');
    $this->rateLimiter->expects($this->never())->method('attempt');
    $this->inner->expects($this->once())->method('runAsAgent')->willReturn($output);

    $this->assertSame($output, $this->decorator()->runAsAgent('other_agent', [], [], 'job'));
  }

  /**
   * Tests the reply when the user has sent too many messages.
   */
  public function testRateLimited(): void {
    $this->rateLimiter->method('attempt')->willReturn(FALSE);
    $this->inner->expects($this->never())->method('runAsAgent');

    $this->assertStringContainsString('take a short break', $this->text($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job')));
  }

  /**
   * Tests the reply to a user without the assistant permission.
   */
  public function testNoPermission(): void {
    $this->permitted = FALSE;
    $this->rateLimiter->expects($this->never())->method('attempt');
    $this->inner->expects($this->never())->method('runAsAgent');

    $this->assertStringContainsString('do not have access', $this->text($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job')));
  }

  /**
   * Tests that an unfinished thread is continued and the reply processed.
   */
  public function testContinuation(): void {
    $history = [['role' => 'user', 'message' => 'Hi']];
    $defaults = ['provider' => 'openai', 'model' => 'm'];
    $context = ['page' => '/x'];
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturnOnConsecutiveCalls(['state'], ['state'], NULL, NULL);
    $calls = $this->recordInnerCalls([
      $this->chatOutput('assistant', 'step'),
      $this->chatOutput('assistant', 'step'),
      $this->chatOutput('assistant', 'Done'),
    ]);

    $this->assertSame('Done!', $this->text($this->decorator()->runAsAgent('openintranet_assistant', $history, $defaults, 'job', FALSE, $context)));

    $this->assertSame([
      ['openintranet_assistant', $history, $defaults, 'job', FALSE, $context, FALSE],
      ['openintranet_assistant', [], $defaults, 'job', FALSE, $context, FALSE],
      ['openintranet_assistant', [], $defaults, 'job', FALSE, $context, FALSE],
    ], $calls());
  }

  /**
   * Tests that a thread finished by the first run is not continued.
   */
  public function testFinishedThreadRunsOnce(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturn(NULL);
    $this->threads->expects($this->never())->method('delete');
    $this->inner->expects($this->once())->method('runAsAgent')->willReturn($this->chatOutput('assistant', 'Hello'));

    $this->assertSame('Hello!', $this->text($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job')));
  }

  /**
   * Tests that the processors run in the order they are given.
   */
  public function testProcessorOrder(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturn(NULL);
    $this->inner->method('runAsAgent')->willReturn($this->chatOutput('assistant', 'x'));

    $output = $this->decorator([$this->suffixProcessor('A'), $this->suffixProcessor('B')])->runAsAgent('openintranet_assistant', [], [], 'job');

    $this->assertSame('xAB', $this->text($output));
  }

  /**
   * Tests that a round that throws drops the unfinished thread.
   */
  public function testFailedRoundDropsTheThread(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturn(['state']);
    $this->threads->expects($this->once())->method('delete')->with('job');
    $first = $this->chatOutput('assistant', 'Working');
    $this->inner->method('runAsAgent')->willReturnCallback(static function () use (&$first): ChatOutput {
      if (NULL === $first) {
        throw new \RuntimeException('Lock failed');
      }

      $output = $first;
      $first = NULL;

      return $output;
    });

    $this->expectException(\RuntimeException::class);
    $this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job');
  }

  /**
   * Tests the reply when the agent does not finish within the rounds.
   */
  public function testUnfinished(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturn(['state']);
    $this->threads->expects($this->once())->method('delete')->with('job');
    $this->inner->expects($this->exactly(3))->method('runAsAgent')->willReturn($this->chatOutput('assistant', 'step'));

    $this->assertStringContainsString('could not finish', $this->text($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job')));
  }

  /**
   * Tests the reply when the model call failed.
   */
  public function testModelFailure(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->inner->method('runAsAgent')->willReturn($this->chatOutput('user', 'What is new?'));

    $this->assertStringContainsString('unavailable right now', $this->text($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job')));
  }

  /**
   * Tests that an empty assistant reply falls back, unprocessed.
   *
   * @param string $text
   *   The reply text.
   */
  #[DataProvider('emptyReplies')]
  public function testEmptyReplyFallsBack(string $text): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->method('get')->willReturn(NULL);
    $this->inner->method('runAsAgent')->willReturn($this->chatOutput('assistant', $text));

    $output = $this->decorator([$this->suffixProcessor('!')])->runAsAgent('openintranet_assistant', [], [], 'job');

    $this->assertSame('The assistant is unavailable right now. Please try again in a moment.', $this->text($output));
  }

  /**
   * Provides assistant replies without text.
   *
   * @return array<string, array{string}>
   *   Reply texts.
   */
  public static function emptyReplies(): array {
    return [
      'empty' => [''],
      'spaces' => ['   '],
      'newlines' => ["\n\t\n"],
    ];
  }

  /**
   * Tests that verbose runs are returned as they are.
   */
  public function testVerbose(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $output = $this->chatOutput('assistant', 'raw');
    $this->inner->expects($this->once())->method('runAsAgent')->willReturn($output);
    $this->threads->expects($this->never())->method('get');

    $this->assertSame($output, $this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job', TRUE, [], TRUE));
  }

  /**
   * Tests that a streamed reply is processed without splitting links.
   */
  public function testStreamedLinksStayWhole(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->threads->expects($this->never())->method('get');
    $this->inner->expects($this->once())->method('runAsAgent')->willReturn($this->streamOutput([
      'See [Jo',
      'hn](https://intra',
      'net/x) now',
      ' and [b',
    ]));

    $output = $this->decorator([$this->hostProcessor()])->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE);

    $this->assertSame(['See ', '[John](/x) now', ' and ', '[b'], $this->chunks($output));
  }

  /**
   * Tests that held text is released once it passes 2048 bytes.
   */
  public function testStreamedHoldBackLimit(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $held = '[' . str_repeat('a', 2047);
    $this->inner->method('runAsAgent')->willReturn($this->streamOutput(['x ', $held, 'b', 'c']));

    $output = $this->decorator([])->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE);

    $this->assertSame(['x ', $held . 'b', 'c'], $this->chunks($output));
  }

  /**
   * Tests that a plain message from a streamed run is processed.
   */
  public function testStreamedPlainMessage(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->inner->method('runAsAgent')->willReturn($this->chatOutput('assistant', 'Hello'));

    $this->assertSame(['Hello!'], $this->chunks($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE)));
  }

  /**
   * Tests that a closed connection stops the stream and drops a held link.
   */
  public function testStreamedStop(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->connection->expects($this->once())->method('keepRunningOnAbort');
    $this->connection->method('aborted')->willReturnOnConsecutiveCalls(FALSE, FALSE, TRUE);
    $this->inner->expects($this->once())->method('runAsAgent')->willReturn($this->streamOutput([
      'See ',
      '[Doc](https://intra',
      'net/d)',
    ]));

    $this->assertSame(['See '], $this->chunks($this->decorator([])->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE)));
  }

  /**
   * Tests that an error during the stream ends the reply with the fallback.
   */
  public function testStreamedError(): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->logger->expects($this->once())->method('error');
    $chunks = static function (): \Generator {
      yield 'Part';

      throw new \RuntimeException('Rate limited');
    };
    $this->inner->method('runAsAgent')->willReturn(new ChatOutput(new ReplyStream($chunks()), [], []));

    $this->assertSame([
      'Part',
      "\n\nThe assistant is unavailable right now. Please try again in a moment.",
    ], $this->chunks($this->decorator([])->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE)));
  }

  /**
   * Tests the streamed fallback when the model gave no text.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The output of the run.
   */
  #[DataProvider('unansweredStreams')]
  public function testStreamedEmptyReplyFallsBack(ChatOutput $output): void {
    $this->rateLimiter->method('attempt')->willReturn(TRUE);
    $this->inner->method('runAsAgent')->willReturn($output);

    $chunks = $this->chunks($this->decorator([])->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE));

    $this->assertSame('The assistant is unavailable right now. Please try again in a moment.', end($chunks));
  }

  /**
   * Provides streamed runs without an answer.
   *
   * @return array<string, array{\Drupal\ai\OperationType\Chat\ChatOutput}>
   *   Outputs.
   */
  public static function unansweredStreams(): array {
    return [
      'failed model call' => [new ChatOutput(new ChatMessage('user', 'What is new?'), [], [])],
      'blank chunks' => [new ChatOutput(new ReplyStream(new \ArrayIterator([' ', "\n"])), [], [])],
    ];
  }

  /**
   * Tests that refusals are streamed when the request streams.
   */
  public function testStreamedRefusals(): void {
    $this->rateLimiter->method('attempt')->willReturn(FALSE);
    $this->inner->expects($this->never())->method('runAsAgent');

    $chunks = $this->chunks($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE));
    $this->assertCount(1, $chunks);
    $this->assertStringContainsString('take a short break', $chunks[0]);

    $this->permitted = FALSE;
    $chunks = $this->chunks($this->decorator()->runAsAgent('openintranet_assistant', [], [], 'job', FALSE, [], TRUE));
    $this->assertCount(1, $chunks);
    $this->assertStringContainsString('do not have access', $chunks[0]);
  }

  /**
   * Makes the inner runner return the outputs in turn and records its calls.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput[] $outputs
   *   The outputs, one per expected call.
   *
   * @return \Closure
   *   Returns the recorded call arguments.
   */
  private function recordInnerCalls(array $outputs): \Closure {
    $calls = [];
    $this->inner->expects($this->exactly(count($outputs)))
      ->method('runAsAgent')
      ->willReturnCallback(function (mixed ...$args) use (&$calls, &$outputs): ChatOutput {
        $calls[] = $args;

        return array_shift($outputs);
      });

    return static function () use (&$calls): array {
      return $calls;
    };
  }

  /**
   * Builds a processor that appends a suffix.
   *
   * @param string $suffix
   *   The text the processor appends.
   *
   * @return \Drupal\openintranet_ai_assistant\Chat\ReplyProcessorInterface
   *   The processor.
   */
  private function suffixProcessor(string $suffix): ReplyProcessorInterface {
    return new class($suffix) implements ReplyProcessorInterface {

      /**
       * Constructs the processor.
       *
       * @param string $suffix
       *   The text to append.
       */
      public function __construct(private readonly string $suffix) {}

      /**
       * {@inheritdoc}
       */
      public function process(string $reply): string {
        return $reply . $this->suffix;
      }

    };
  }

  /**
   * Builds the decorator.
   *
   * @param \Drupal\openintranet_ai_assistant\Chat\ReplyProcessorInterface[]|null $processors
   *   The reply processors; by default one that appends "!".
   *
   * @return \Drupal\openintranet_ai_assistant\Chat\AgentRunnerDecorator
   *   The decorator wired to the mocked services.
   */
  private function decorator(?array $processors = NULL): AgentRunnerDecorator {
    $factory = $this->createMock(PrivateTempStoreFactory::class);
    $factory->method('get')->with('ai_assistant_threads')->willReturn($this->threads);
    $processors ??= [$this->suffixProcessor('!')];
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')->with('use openintranet assistant')->willReturn($this->permitted);
    $config = $this->getConfigFactoryStub([
      'openintranet_ai_assistant.settings' => [
        'agents' => ['openintranet_assistant'],
        'max_continue_rounds' => 2,
      ],
    ]);
    $decorator = new AgentRunnerDecorator(
      $this->inner,
      new AgentContinuation($factory, $config),
      new ReplyFinisher($processors),
      $this->rateLimiter,
      $config,
      $account,
      $this->connection,
      $this->logger,
    );
    $decorator->setStringTranslation($this->getStringTranslationStub());

    return $decorator;
  }

  /**
   * Builds a chat output.
   *
   * @param string $role
   *   The message role.
   * @param string $text
   *   The message text.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput
   *   The chat output holding one message.
   */
  private function chatOutput(string $role, string $text): ChatOutput {
    return new ChatOutput(new ChatMessage($role, $text), [], []);
  }

  /**
   * Builds a streamed chat output.
   *
   * @param string[] $texts
   *   The chunks.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatOutput
   *   The chat output holding the stream.
   */
  private function streamOutput(array $texts): ChatOutput {
    return new ChatOutput(new ReplyStream(new \ArrayIterator($texts)), [], []);
  }

  /**
   * Returns the chunks of a streamed chat output.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The streamed chat output.
   *
   * @return string[]
   *   The chunk texts.
   */
  private function chunks(ChatOutput $output): array {
    $stream = $output->getNormalized();
    assert($stream instanceof ReplyStream);
    $chunks = [];

    foreach ($stream as $chunk) {
      $chunks[] = $chunk->getText();
    }

    return $chunks;
  }

  /**
   * Builds a processor that makes intranet links relative.
   *
   * @return \Drupal\openintranet_ai_assistant\Chat\ReplyProcessorInterface
   *   The processor.
   */
  private function hostProcessor(): ReplyProcessorInterface {
    return new class() implements ReplyProcessorInterface {

      /**
       * {@inheritdoc}
       */
      public function process(string $reply): string {
        return str_replace('](https://intranet/', '](/', $reply);
      }

    };
  }

  /**
   * Returns the text of a chat output.
   *
   * @param \Drupal\ai\OperationType\Chat\ChatOutput $output
   *   The chat output holding one message.
   *
   * @return string
   *   The message text.
   */
  private function text(ChatOutput $output): string {
    $message = $output->getNormalized();
    assert($message instanceof ChatMessage);

    return $message->getText();
  }

}
