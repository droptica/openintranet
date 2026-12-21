<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Turns markdown links to this site's host into relative paths.
 */
final class OwnHostLinkProcessor implements ReplyProcessorInterface {

  /**
   * The delimiter of the link pattern.
   */
  private const string PATTERN_DELIMITER = '#';

  /**
   * The part of the link pattern before the host.
   */
  private const string PATTERN_START = '#\]\(https?://';

  /**
   * The part of the link pattern after the host.
   */
  private const string PATTERN_END = '(?::\d+)?(/[^)\s]*)?\)#i';

  /**
   * Constructs the processor.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function process(string $reply): string {
    $host = $this->requestStack->getCurrentRequest()?->getHost();

    if (
      NULL === $host
      || '' === $host
    ) {
      return $reply;
    }

    $pattern = self::PATTERN_START . preg_quote($host, self::PATTERN_DELIMITER) . self::PATTERN_END;

    return preg_replace_callback(
      $pattern,
      static fn(array $match): string => '](' . ('' === ($match[1] ?? '') ? '/' : $match[1]) . ')',
      $reply,
    ) ?? $reply;
  }

}
