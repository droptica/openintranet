<?php

declare(strict_types=1);

namespace Drupal\openintranet_forum\Hook;

use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Install hook implementations for the forum module.
 */
final class ForumInstallHooks {

  private const string MODULE = 'openintranet_forum';

  private const string BODY_STORAGE = 'field.storage.node.body';

  /**
   * Constructs a ForumInstallHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigInstallerInterface $configInstaller
   *   The config installer.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigInstallerInterface $configInstaller,
  ) {}

  /**
   * Implements hook_module_preinstall().
   *
   * The forum post body field needs the node body storage, which install
   * profiles such as minimal do not create.
   */
  #[Hook('module_preinstall')]
  public function modulePreinstall(string $module, bool $is_syncing = FALSE): void {
    if (self::MODULE !== $module) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('field_storage_config');
    if (NULL !== $storage->load('node.body')) {
      return;
    }

    if ($is_syncing && $this->configInstaller->getSourceStorage()?->exists(self::BODY_STORAGE)) {
      return;
    }

    $storage->create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'text_with_summary',
      'translatable' => TRUE,
      'persist_with_no_fields' => TRUE,
    ])->save();
  }

}
