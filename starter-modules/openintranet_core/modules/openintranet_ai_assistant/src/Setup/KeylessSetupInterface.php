<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

/**
 * Sets up a provider when no key environment variable is given.
 *
 * Tag a service "openintranet_ai_assistant.keyless_setup" to add one.
 */
interface KeylessSetupInterface {

  /**
   * Whether this setup handles the provider.
   *
   * @param string $provider_id
   *   The AI provider plugin ID.
   *
   * @return bool
   *   TRUE when this setup handles the provider.
   */
  public function applies(string $provider_id): bool;

  /**
   * Sets the provider up.
   *
   * @return bool
   *   Whether the provider can now be used. Failures are logged, not thrown.
   */
  public function setUp(): bool;

}
