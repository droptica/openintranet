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
   * The pattern of a link whose target has escaped slashes.
   */
  private const string ESCAPED_TARGET_PATTERN = '#\]\(([^)\s]*\\\\/[^)\s]*)\)#';

  /**
   * A slash as the model may escape it.
   */
  private const string ESCAPED_SLASH = '\\/';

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
   *
   * @param string $text
   *   The reply text.
   *
   * @return string
   *   The text with unescaped link targets.
   */
  private function unescapeLinkTargets(string $text): string {
    return preg_replace_callback(
      self::ESCAPED_TARGET_PATTERN,
      static fn(array $match): string => '](' . str_replace(self::ESCAPED_SLASH, '/', $match[1]) . ')',
      $text,
    ) ?? $text;
  }

}
