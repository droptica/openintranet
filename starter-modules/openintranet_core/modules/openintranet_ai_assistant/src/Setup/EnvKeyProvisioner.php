<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\key\KeyInterface;

/**
 * Keeps a key entity that reads its value from an environment variable.
 */
final class EnvKeyProvisioner {

  /**
   * Constructs the repository.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Creates the key, or points an existing one at the variable.
   */
  public function ensure(string $key_id, string $label, string $api_key_env): KeyInterface {
    $storage = $this->entityTypeManager->getStorage('key');
    $key = $storage->load($key_id);

    if (
      $key instanceof KeyInterface
      && 'env' !== $key->get('key_provider')
    ) {
      return $key;
    }

    $key ??= $storage->create([
      'id' => $key_id,
      'key_type' => 'authentication',
      'key_input' => 'none',
    ]);
    assert($key instanceof KeyInterface);

    $key->set('label', $label);
    $key->set('description', 'Read from the ' . $api_key_env . ' environment variable.');
    $key->set('key_provider', 'env');
    $key->set('key_provider_settings', [
      'env_variable' => $api_key_env,
      'base64_encoded' => FALSE,
      'strip_line_breaks' => TRUE,
    ]);
    $key->save();

    return $key;
  }

}
