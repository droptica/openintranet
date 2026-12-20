<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

use Drupal\ai\Service\HostnameFilter;

/**
 * Repairs markdown link targets with JSON-escaped slashes, then filters.
 *
 * Models write "/a/b" as "\/a\/b"; the parent filter reads that as a
 * protocol-relative "//a" host and drops the link.
 */
final class LinkUnescapingHostnameFilter extends HostnameFilter {

  /**
   * {@inheritdoc}
   */
  public function filterText(string $text): string {
    if (TRUE === $this->isFullTrustEnabled()) {
      return parent::filterText($text);
    }

    return parent::filterText($this->unescapeLinkTargets($text));
  }

  /**
   * Replaces "\/" with "/" inside markdown link and image targets.
   */
  private function unescapeLinkTargets(string $text): string {
    return preg_replace_callback(
      '#\]\(([^)\s]*\\\\/[^)\s]*)\)#',
      static fn(array $match): string => '](' . str_replace('\\/', '/', $match[1]) . ')',
      $text,
    ) ?? $text;
  }

}
