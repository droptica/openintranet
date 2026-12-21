<?php

declare(strict_types=1);

namespace Drupal\openintranet_ai_assistant\Setup;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\key\KeyInterface;

/**
 * Keeps a key entity that reads its value from an environment variable.
 */
final class EnvKeyProvisioner implements EnvKeyProvisionerInterface {

  /**
   * The key provider that reads an environment variable.
   */
  private const string ENV_PROVIDER = 'env';

  /**
   * The key type of an API key.
   */
  private const string AUTHENTICATION_TYPE = 'authentication';

  /**
   * The key input that asks for no value.
   */
  private const string NO_INPUT = 'none';

  /**
   * The key property with its ID.
   */
  private const string ID_PROPERTY = 'id';

  /**
   * The key property with its type.
   */
  private const string TYPE_PROPERTY = 'key_type';

  /**
   * The key property with its input.
   */
  private const string INPUT_PROPERTY = 'key_input';

  /**
   * The key property with its label.
   */
  private const string LABEL_PROPERTY = 'label';

  /**
   * The key property with its description.
   */
  private const string DESCRIPTION_PROPERTY = 'description';

  /**
   * The key property with the settings of its provider.
   */
  private const string PROVIDER_SETTINGS_PROPERTY = 'key_provider_settings';

  /**
   * The setting of the environment variable provider that names the variable.
   */
  private const string ENV_VARIABLE_SETTING = 'env_variable';

  /**
   * The setting that tells whether the value is base64 encoded.
   */
  private const string BASE64_SETTING = 'base64_encoded';

  /**
   * The setting that strips line breaks from the value.
   */
  private const string STRIP_LINE_BREAKS_SETTING = 'strip_line_breaks';

  /**
   * Constructs the provisioner.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function ensure(string $key_id, string $label, string $api_key_env): KeyInterface {
    $storage = $this->entityTypeManager->getStorage(self::KEY_ENTITY_TYPE);
    $key = $storage->load($key_id);

    if (
      $key instanceof KeyInterface
      && self::ENV_PROVIDER !== $key->get(self::KEY_PROVIDER_PROPERTY)
    ) {
      return $key;
    }

    $key ??= $storage->create([
      self::ID_PROPERTY => $key_id,
      self::TYPE_PROPERTY => self::AUTHENTICATION_TYPE,
      self::INPUT_PROPERTY => self::NO_INPUT,
    ]);
    assert($key instanceof KeyInterface);

    $key->set(self::LABEL_PROPERTY, $label);
    $key->set(self::DESCRIPTION_PROPERTY, 'Read from the ' . $api_key_env . ' environment variable.');
    $key->set(self::KEY_PROVIDER_PROPERTY, self::ENV_PROVIDER);
    $key->set(self::PROVIDER_SETTINGS_PROPERTY, [
      self::ENV_VARIABLE_SETTING => $api_key_env,
      self::BASE64_SETTING => FALSE,
      self::STRIP_LINE_BREAKS_SETTING => TRUE,
    ]);
    $key->save();

    return $key;
  }

}
