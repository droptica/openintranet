<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Chat;

/**
 * The PHP connection status functions.
 */
final class ClientConnection implements ClientConnectionInterface {

  /**
   * {@inheritdoc}
   */
  public function keepRunningOnAbort(): void {
    ignore_user_abort(TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function aborted(): bool {
    return 1 === connection_aborted();
  }

}
