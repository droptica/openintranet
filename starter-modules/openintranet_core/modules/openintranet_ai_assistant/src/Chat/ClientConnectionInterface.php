<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

/**
 * The browser connection of the current streamed response.
 */
interface ClientConnectionInterface {

  /**
   * Keeps PHP running when the browser goes away, so the reply can be saved.
   */
  public function keepRunningOnAbort(): void;

  /**
   * Whether the browser has closed the connection.
   *
   * PHP only notices once a write to the closed connection has failed.
   *
   * @return bool
   *   TRUE when the browser is gone.
   */
  public function aborted(): bool;

}
