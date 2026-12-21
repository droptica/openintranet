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
   * The prefix of the flood identifier of a user.
   */
  private const string IDENTIFIER_PREFIX = 'user:';

  /**
   * Constructs the rate limiter.
   *
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   The flood service.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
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
    $limit = (int) $config->get(Assistant::FLOOD_LIMIT);
    $window = (int) $config->get(Assistant::FLOOD_WINDOW);
    $identifier = self::IDENTIFIER_PREFIX . $this->currentUser->id();

    if (FALSE === $this->flood->isAllowed(self::EVENT, $limit, $window, $identifier)) {
      return FALSE;
    }

    $this->flood->register(self::EVENT, $window, $identifier);

    return TRUE;
  }

}
