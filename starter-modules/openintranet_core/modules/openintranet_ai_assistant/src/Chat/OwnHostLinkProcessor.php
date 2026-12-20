<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Turns markdown links to this site's host into relative paths.
 */
final class OwnHostLinkProcessor implements ReplyProcessorInterface {

  /**
   * Constructs the processor.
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

    $pattern = '#\]\(https?://' . preg_quote($host, '#') . '(?::\d+)?(/[^)\s]*)?\)#i';

    return preg_replace_callback(
      $pattern,
      static fn(array $match): string => '](' . ('' === ($match[1] ?? '') ? '/' : $match[1]) . ')',
      $reply,
    ) ?? $reply;
  }

}
