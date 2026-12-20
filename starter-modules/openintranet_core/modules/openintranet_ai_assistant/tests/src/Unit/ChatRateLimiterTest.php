<?php

declare(strict_types=1);

namespace Drupal\Tests\openintranet_ai_assistant\Unit;

use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Chat\ChatRateLimiter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the chat rate limiter.
 */
#[CoversClass(ChatRateLimiter::class)]
#[Group('openintranet_ai_assistant')]
final class ChatRateLimiterTest extends UnitTestCase {

  /**
   * Tests that a message is counted per user while the window allows it.
   */
  public function testAttempt(): void {
    $account = $this->createMock(AccountInterface::class);
    $account->method('id')->willReturn(7);
    $flood = $this->createMock(FloodInterface::class);
    $flood->method('isAllowed')
      ->with(ChatRateLimiter::EVENT, 30, 3600, 'user:7')
      ->willReturnOnConsecutiveCalls(TRUE, FALSE);
    $flood->expects($this->once())->method('register')->with(ChatRateLimiter::EVENT, 3600, 'user:7');
    $limiter = new ChatRateLimiter($flood, $account, $this->getConfigFactoryStub([
      'openintranet_ai_assistant.settings' => ['flood_limit' => 30, 'flood_window' => 3600],
    ]));

    $this->assertTrue($limiter->attempt());
    $this->assertFalse($limiter->attempt());
  }

}
