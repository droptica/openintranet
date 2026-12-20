<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\openintranet_ai_assistant\Assistant;

/**
 * Caps how many chat messages one user may send per window.
 */
final class ChatRateLimiter implements ChatRateLimiterInterface {

  /**
   * The flood event name.
   */
  public const string EVENT = 'openintranet_ai_assistant.chat';

  /**
   * Constructs the rate limiter.
   */
  public function __construct(
    private readonly FloodInterface $flood,
    private readonly AccountInterface $currentUser,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attempt(): bool {
    $config = $this->configFactory->get(Assistant::SETTINGS);
    $limit = (int) $config->get('flood_limit');
    $window = (int) $config->get('flood_window');
    $identifier = 'user:' . $this->currentUser->id();

    if (FALSE === $this->flood->isAllowed(self::EVENT, $limit, $window, $identifier)) {
      return FALSE;
    }

    $this->flood->register(self::EVENT, $window, $identifier);

    return TRUE;
  }

}
