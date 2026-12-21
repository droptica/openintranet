<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\openintranet_ai_assistant\Chat\OwnHostLinkProcessor;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests the own-host link processor.
 */
#[CoversClass(OwnHostLinkProcessor::class)]
#[Group('openintranet_ai_assistant')]
final class OwnHostLinkProcessorTest extends UnitTestCase {

  /**
   * Tests the rewrite.
   *
   * @param string $reply
   *   The assistant reply.
   * @param string $expected
   *   The reply with own-host links made relative.
   */
  #[DataProvider('providerProcess')]
  public function testProcess(string $reply, string $expected): void {
    $stack = new RequestStack();
    $stack->push(Request::create('https://intranet.example.com/chat'));

    $this->assertSame($expected, (new OwnHostLinkProcessor($stack))->process($reply));
  }

  /**
   * Data for testProcess().
   *
   * @return array<string, array{string, string}>
   *   Reply and expected result.
   */
  public static function providerProcess(): array {
    return [
      'own host' => ['See [Rules](https://intranet.example.com/node/1).', 'See [Rules](/node/1).'],
      'own host with port' => ['[A](http://intranet.example.com:8443/a?b=1)', '[A](/a?b=1)'],
      'own host root' => ['[Home](https://intranet.example.com)', '[Home](/)'],
      'other host' => ['[X](https://example.org/node/1)', '[X](https://example.org/node/1)'],
      'host as prefix of another' => [
        '[X](https://intranet.example.com.evil.org/a)',
        '[X](https://intranet.example.com.evil.org/a)',
      ],
      'relative' => ['[X](/node/1)', '[X](/node/1)'],
    ];
  }

  /**
   * Tests that nothing changes without a request.
   */
  public function testNoRequest(): void {
    $this->assertSame('[A](https://a.example/x)', (new OwnHostLinkProcessor(new RequestStack()))->process('[A](https://a.example/x)'));
  }

}
